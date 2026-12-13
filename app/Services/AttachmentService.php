<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\User;
use App\Rules\AllowedAttachment;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Penyimpanan lampiran (core) untuk materi, tugas, dan jawaban siswa.
 *
 * - Disk privat (config `lampiran.disk`, bawaan storage/app/private/lampiran), nama berkas acak
 *   tanpa ekstensi; nama asli hanya di kolom `nama_asli`.
 * - `mime` adalah hasil deteksi isi di server (finfo), bukan Content-Type dari browser.
 * - Validasi jenis/ukuran lewat App\Rules\AllowedAttachment (dipakai Form Request modul).
 * - Unduhan selalu lewat route `lampiran.unduh` yang diotorisasi AttachmentPolicy.
 */
class AttachmentService
{
    public function __construct(protected AttachmentPreviewService $previews) {}

    /**
     * Kait setelah lampiran diduplikasi (mis. pratinjau Tahap E ikut disalin).
     *
     * @var array<int|string, Closure(Attachment, Attachment, Closure(string, string): void): void>
     */
    protected static array $duplicateHooks = [];

    /**
     * Daftarkan kait yang dijalankan setiap kali lampiran diduplikasi: fn (Attachment $asal, Attachment $salinan,
     * Closure $track). Kait yang menulis berkas turunan (mis. pratinjau) wajib memanggil $track($disk, $path)
     * untuk setiap berkas baru, sehingga berkas itu ikut dibersihkan bila proses pemanggil gagal. Kait dengan
     * $key yang sama menggantikan yang lama (provider yang di-boot ulang tidak mendaftarkannya dua kali).
     *
     * @param  Closure(Attachment, Attachment, Closure(string, string): void): void  $hook
     */
    public static function afterDuplicate(Closure $hook, ?string $key = null): void
    {
        if ($key === null) {
            static::$duplicateHooks[] = $hook;

            return;
        }

        static::$duplicateHooks[$key] = $hook;
    }

    /**
     * Lepas semua kait duplikasi (untuk test).
     */
    public static function flushDuplicateHooks(): void
    {
        static::$duplicateHooks = [];
    }

    /**
     * Daftarkan model pemilik lampiran ke morph map dengan alias pendek (tidak ada nama kelas di
     * database). Dipanggil dari service provider modul pemilik, mis. registerAttachable('materi', Material::class).
     *
     * @param  class-string<Model>  $model
     */
    public static function registerAttachable(string $alias, string $model): void
    {
        Relation::morphMap([$alias => $model]);
    }

    /**
     * Aturan validasi satu berkas (gabungkan dengan 'array', 'max:n' untuk banyak berkas).
     *
     * @return list<mixed>
     */
    public static function fileRules(): array
    {
        return ['file', new AllowedAttachment];
    }

    public static function maxFilesPerUpload(): int
    {
        return max(1, (int) config('lampiran.maks_per_unggah', 10));
    }

    /**
     * Simpan berkas yang sudah lolos validasi sebagai lampiran $attachable.
     */
    public function store(Model $attachable, UploadedFile $file, User $uploader): Attachment
    {
        $alias = $attachable->getMorphClass();

        if (Relation::getMorphedModel($alias) === null) {
            throw new LogicException($attachable::class.' belum didaftarkan lewat AttachmentService::registerAttachable().');
        }

        $disk = (string) config('lampiran.disk');
        $directory = now()->format('Y/m');
        $name = Str::random(40);
        $mime = (string) $file->getMimeType();
        $size = (int) $file->getSize();

        $path = Storage::disk($disk)->putFileAs($directory, $file, $name);

        if ($path === false) {
            throw new LogicException('Berkas gagal disimpan.');
        }

        try {
            $attachment = new Attachment;
            $attachment->forceFill([
                'attachable_type' => $alias,
                'attachable_id' => $attachable->getKey(),
                'disk' => $disk,
                'path' => $path,
                'nama_asli' => static::cleanName($file->getClientOriginalName()),
                'mime' => $mime,
                'ukuran' => $size,
                'diunggah_oleh' => $uploader->id,
            ])->save();
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }

        // Berkas Office: pratinjau PDF dibuat di antrean (setelah commit), tidak pernah di dalam request.
        $this->previews->queue($attachment);

        return $attachment;
    }

    /**
     * @param  iterable<UploadedFile>  $files
     * @return list<Attachment>
     */
    public function storeMany(Model $attachable, iterable $files, User $uploader): array
    {
        $stored = [];

        foreach ($files as $file) {
            $stored[] = $this->store($attachable, $file, $uploader);
        }

        return $stored;
    }

    /**
     * Salin lampiran (berkas fisik ke path acak baru di disk yang sama, beserta metadata) menjadi lampiran
     * $owner, mis. saat menyalin course. $track dipanggil untuk setiap berkas yang ditulis, sebelum baris
     * database dibuat, agar pemanggil bisa menghapusnya bila transaksinya gagal.
     *
     * @param  Closure(string, string): void|null  $track  fn (string $disk, string $path)
     */
    public function duplicate(Attachment $source, Model $owner, ?Closure $track = null): Attachment
    {
        $alias = $owner->getMorphClass();

        if (Relation::getMorphedModel($alias) === null) {
            throw new LogicException($owner::class.' belum didaftarkan lewat AttachmentService::registerAttachable().');
        }

        $track ??= function (string $disk, string $path): void {};
        $disk = Storage::disk($source->disk);

        if (! $disk->exists($source->path)) {
            throw new LogicException("Berkas lampiran {$source->id} tidak ditemukan di disk.");
        }

        $path = now()->format('Y/m').'/'.Str::random(40);
        $disk->copy($source->path, $path);
        $track($source->disk, $path);

        // Kolom pratinjau tidak ikut disalin apa adanya (berkas pratinjau tidak boleh dipakai bersama);
        // kait pratinjau mengisinya.
        $copy = $source->replicate(['pratinjau_path', 'pratinjau_status', 'pratinjau_error', 'pratinjau_dibuat_pada']);
        $copy->forceFill([
            'attachable_type' => $alias,
            'attachable_id' => $owner->getKey(),
            'path' => $path,
        ])->save();

        foreach (static::$duplicateHooks as $hook) {
            $hook($source, $copy, $track);
        }

        return $copy;
    }

    /**
     * Soft delete: berkas (dan pratinjaunya) tetap di disk (docs/RENCANA-LMS.md). Hapus permanen lewat forceDelete().
     */
    public function delete(Attachment $attachment): void
    {
        $attachment->delete();
    }

    /**
     * Respons unduhan: nama asli di Content-Disposition (RFC 6266, dengan cadangan ASCII),
     * inline hanya untuk PDF dan gambar, `nosniff`, dan tanpa path penyimpanan.
     */
    public function download(Attachment $attachment): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);
        $name = static::cleanName($attachment->nama_asli);
        $fallback = preg_replace('/[^\x20-\x7E]|[%\/\\\\"]/', '_', Str::ascii($name)) ?: 'berkas';

        return $disk->response($attachment->path, $name, [
            'Content-Type' => $attachment->isInline() ? $attachment->mime : 'application/octet-stream',
            'Content-Length' => (string) $attachment->ukuran,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $attachment->isInline() ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
                $name,
                $fallback,
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Nama asli yang aman disimpan dan dipakai di header: tanpa direktori, karakter kontrol,
     * atau garis miring; paling panjang 255 karakter.
     */
    public static function cleanName(string $name): string
    {
        $name = str_replace(['/', '\\'], '_', $name);
        $name = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
        $name = trim($name, " .\t");
        $name = mb_substr($name, -255);

        return $name !== '' ? $name : 'berkas';
    }
}
