<?php

namespace App\Services;

use App\Enums\PreviewStatus;
use App\Exceptions\PreviewConversionException;
use App\Jobs\ConvertAttachmentPreview;
use App\Models\Attachment;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Pratinjau PDF lampiran Office (docs/RENCANA-FITUR-2.md Tahap E).
 *
 * - Berkas berekstensi `pratinjau.ekstensi` diberi status `menunggu` saat disimpan, lalu job
 *   ConvertAttachmentPreview (antrean, setelah commit) mengirimnya ke route LibreOffice Gotenberg.
 * - Hasil PDF disimpan di disk lampiran yang sama, path `pratinjau/Y/m/{40 karakter acak}`; path tidak
 *   pernah dikirim ke browser. Hak akses sama dengan berkas asli (AttachmentPolicy::download).
 * - Siklus hidup mengikuti lampiran: soft delete menyimpan pratinjau, hapus permanen menghapusnya
 *   (Attachment::booted), salin course menyalinnya (hook afterDuplicate) atau mengantrekan konversi baru.
 */
class AttachmentPreviewService
{
    /**
     * Ekstensi nama asli (huruf kecil) yang dikonversi.
     *
     * @return list<string>
     */
    public static function extensions(): array
    {
        /** @var list<string> $extensions */
        $extensions = config('pratinjau.ekstensi', []);

        return $extensions;
    }

    public function isConvertible(Attachment $attachment): bool
    {
        return in_array(static::extensionOf($attachment->nama_asli), static::extensions(), true);
    }

    public static function extensionOf(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    /**
     * Tandai `menunggu` lalu antrekan konversi bila lampiran bisa dikonversi. Mengembalikan true bila
     * diantrekan. Job baru berjalan setelah transaksi pemanggil di-commit.
     */
    public function queue(Attachment $attachment): bool
    {
        if (! config('pratinjau.aktif', true) || ! $this->isConvertible($attachment)) {
            return false;
        }

        $attachment->forceFill([
            'pratinjau_status' => PreviewStatus::Menunggu,
            'pratinjau_error' => null,
        ])->saveQuietly();

        ConvertAttachmentPreview::dispatch($attachment->id);

        return true;
    }

    /**
     * Dipanggil job: konversi lewat Gotenberg dan simpan hasilnya. Idempoten: lampiran yang sudah punya
     * pratinjau siap atau sudah dihapus permanen dilewati.
     *
     * @throws PreviewConversionException
     */
    public function convert(string $attachmentId): void
    {
        $attachment = Attachment::withTrashed()->find($attachmentId);

        if ($attachment === null || $attachment->pratinjau_status === PreviewStatus::Siap) {
            return;
        }

        $disk = Storage::disk($attachment->disk);

        if (! $disk->exists($attachment->path)) {
            throw PreviewConversionException::permanent('Berkas asli tidak ditemukan.');
        }

        $maxInput = max(1, (int) config('pratinjau.maks_input_kb')) * 1024;

        if ($disk->size($attachment->path) > $maxInput) {
            throw PreviewConversionException::permanent(
                'Berkas terlalu besar untuk dibuat pratinjaunya (maks. '.static::megabytes($maxInput).').',
            );
        }

        $temp = tempnam(sys_get_temp_dir(), 'pratinjau');

        if ($temp === false) {
            throw PreviewConversionException::temporary('Ruang sementara untuk pratinjau tidak tersedia.');
        }

        try {
            $this->requestPdf($attachment, $temp);
            $this->storePdf($attachment, $temp);
        } finally {
            @unlink($temp);
        }
    }

    /**
     * Tandai gagal dengan alasan singkat (hanya bila masih menunggu; pratinjau yang sudah siap tidak ditimpa).
     */
    public function markFailed(string $attachmentId, string $reason): void
    {
        Attachment::withTrashed()
            ->whereKey($attachmentId)
            ->where('pratinjau_status', PreviewStatus::Menunggu->value)
            ->update([
                'pratinjau_status' => PreviewStatus::Gagal->value,
                'pratinjau_error' => Str::limit($reason, 250),
                'pratinjau_path' => null,
            ]);
    }

    /**
     * Kait AttachmentService::afterDuplicate(): pratinjau yang siap ikut disalin (berkas baru dicatat lewat
     * $track agar dibersihkan bila proses pemanggil gagal); selain itu konversi baru diantrekan.
     *
     * @param  Closure(string, string): void  $track
     */
    public function duplicate(Attachment $source, Attachment $copy, Closure $track): void
    {
        $disk = Storage::disk($source->disk);

        if ($source->pratinjau_status === PreviewStatus::Siap
            && $source->pratinjau_path !== null
            && $disk->exists($source->pratinjau_path)) {
            $path = static::newPath();
            $disk->copy($source->pratinjau_path, $path);
            $track($source->disk, $path);

            $copy->forceFill([
                'pratinjau_path' => $path,
                'pratinjau_status' => PreviewStatus::Siap,
                'pratinjau_error' => null,
                'pratinjau_dibuat_pada' => $source->pratinjau_dibuat_pada,
            ])->saveQuietly();

            return;
        }

        $this->queue($copy);
    }

    /**
     * Respons PDF pratinjau: inline, application/pdf, nosniff, cache privat. Null bila belum/tidak ada.
     */
    public function response(Attachment $attachment): ?StreamedResponse
    {
        if ($attachment->pratinjau_status !== PreviewStatus::Siap || $attachment->pratinjau_path === null) {
            return null;
        }

        $disk = Storage::disk($attachment->disk);

        if (! $disk->exists($attachment->pratinjau_path)) {
            return null;
        }

        $base = pathinfo(AttachmentService::cleanName($attachment->nama_asli), PATHINFO_FILENAME);
        $name = ($base !== '' ? $base : 'pratinjau').'.pdf';
        $fallback = preg_replace('/[^\x20-\x7E]|[%\/\\\\"]/', '_', Str::ascii($name)) ?: 'pratinjau.pdf';

        return $disk->response($attachment->pratinjau_path, $name, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) $disk->size($attachment->pratinjau_path),
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $name, $fallback),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Data pratinjau untuk halaman dan polling ringan (tanpa path). Null bila tidak ada pratinjau PDF (gambar,
     * berkas lain, atau berkas Office yang belum pernah diantrekan). PDF asli selalu `siap` dengan URL unduhnya
     * (dilayani inline); berkas Office mengikuti `pratinjau_status`.
     *
     * @return array{status: string, pesan: string|null, url: string|null, status_url: string}|null
     */
    public function state(Attachment $attachment): ?array
    {
        $statusUrl = route('lampiran.pratinjau.status', $attachment, false);

        if ($attachment->mime === 'application/pdf') {
            return [
                'status' => PreviewStatus::Siap->value,
                'pesan' => null,
                'url' => route('lampiran.unduh', $attachment, false),
                'status_url' => $statusUrl,
            ];
        }

        $status = $attachment->pratinjau_status;

        if ($status === null) {
            return null;
        }

        return [
            'status' => $status->value,
            'pesan' => $status === PreviewStatus::Gagal ? $attachment->pratinjau_error : null,
            'url' => $status === PreviewStatus::Siap ? route('lampiran.pratinjau', $attachment, false) : null,
            'status_url' => $statusUrl,
        ];
    }

    /**
     * Kirim berkas ke Gotenberg; PDF ditulis langsung ke $target (tidak ditampung di memori).
     *
     * @throws PreviewConversionException
     */
    protected function requestPdf(Attachment $attachment, string $target): void
    {
        $stream = Storage::disk($attachment->disk)->readStream($attachment->path);

        if (! is_resource($stream)) {
            throw PreviewConversionException::permanent('Berkas asli tidak dapat dibaca.');
        }

        $maxOutput = max(1, (int) config('pratinjau.maks_output_kb')) * 1024;
        $tooLarge = PreviewConversionException::permanent(
            'Hasil pratinjau terlalu besar (maks. '.static::megabytes($maxOutput).').',
        );

        try {
            // Nama berkas ke Gotenberg hanya penentu format bagi LibreOffice; nama asli tidak dikirim.
            $response = Http::timeout(max(1, (int) config('pratinjau.timeout')))
                ->connectTimeout(max(1, (int) config('pratinjau.connect_timeout')))
                ->withHeaders(['Gotenberg-Trace' => $attachment->id])
                ->withOptions([
                    'sink' => $target,
                    // Hentikan unduhan begitu melewati batas ukuran hasil.
                    'progress' => function (int $total, int $downloaded) use ($maxOutput, $tooLarge): void {
                        if ($total > $maxOutput || $downloaded > $maxOutput) {
                            throw $tooLarge;
                        }
                    },
                ])
                ->attach('files', $stream, 'dokumen.'.static::extensionOf($attachment->nama_asli))
                ->post(config('pratinjau.gotenberg_url').'/forms/libreoffice/convert');
        } catch (Throwable $e) {
            if ($this->causedBy($e, PreviewConversionException::class) !== null) {
                throw $tooLarge;
            }

            if ($e instanceof ConnectionException) {
                throw PreviewConversionException::temporary('Layanan pratinjau tidak dapat dihubungi atau terlalu lama merespons.');
            }

            report($e);

            throw PreviewConversionException::temporary('Terjadi kesalahan saat menghubungi layanan pratinjau.');
        }

        // Aliran berkas asli ditutup oleh Guzzle saat permintaan selesai dibuang dari memori.
        $this->guardResponse($response);

        clearstatcache(true, $target);
        $size = (int) @filesize($target);

        if ($size > $maxOutput) {
            throw $tooLarge;
        }

        $handle = @fopen($target, 'rb');
        $magic = $handle === false ? '' : (string) fread($handle, 5);

        if ($handle !== false) {
            fclose($handle);
        }

        if ($size === 0 || $magic !== '%PDF-') {
            throw PreviewConversionException::permanent('Hasil konversi bukan PDF yang valid.');
        }
    }

    /**
     * @throws PreviewConversionException
     */
    protected function guardResponse(Response $response): void
    {
        $status = $response->status();

        if ($response->successful()) {
            return;
        }

        if ($status === 429 || $status === 408 || $status >= 500) {
            throw PreviewConversionException::temporary("Layanan pratinjau sedang bermasalah (HTTP {$status}).");
        }

        if ($status === 413) {
            throw PreviewConversionException::permanent('Berkas terlalu besar untuk layanan pratinjau.');
        }

        throw PreviewConversionException::permanent(
            'Berkas tidak dapat dikonversi ke PDF (mungkin rusak atau dilindungi kata sandi).',
        );
    }

    /**
     * Simpan PDF di disk lampiran dan tandai siap. Bila lampiran sudah dihapus permanen atau pratinjau lain
     * sudah tersimpan lebih dulu (job ganda), berkas baru dihapus lagi.
     */
    protected function storePdf(Attachment $attachment, string $temp): void
    {
        $disk = Storage::disk($attachment->disk);
        $path = static::newPath();
        $handle = fopen($temp, 'rb');

        if ($handle === false) {
            throw PreviewConversionException::temporary('Hasil pratinjau tidak dapat dibaca.');
        }

        try {
            $disk->writeStream($path, $handle);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        try {
            $saved = DB::transaction(function () use ($attachment, $path): bool {
                $fresh = Attachment::withTrashed()->lockForUpdate()->find($attachment->id);

                if ($fresh === null || $fresh->pratinjau_status === PreviewStatus::Siap) {
                    return false;
                }

                $fresh->forceFill([
                    'pratinjau_path' => $path,
                    'pratinjau_status' => PreviewStatus::Siap,
                    'pratinjau_error' => null,
                    'pratinjau_dibuat_pada' => now(),
                ])->saveQuietly();

                return true;
            });
        } catch (Throwable $e) {
            $disk->delete($path);

            throw $e;
        }

        if (! $saved) {
            $disk->delete($path);
        }
    }

    public static function newPath(): string
    {
        return 'pratinjau/'.now()->format('Y/m').'/'.Str::random(40);
    }

    protected static function megabytes(int $bytes): string
    {
        if ($bytes < 1048576) {
            return max(1, intdiv($bytes, 1024)).' KB';
        }

        return rtrim(rtrim(number_format($bytes / 1048576, 1, ',', ''), '0'), ',').' MB';
    }

    /**
     * @param  class-string<Throwable>  $class
     */
    protected function causedBy(Throwable $e, string $class): ?Throwable
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof $class) {
                return $current;
            }
        }

        return null;
    }
}
