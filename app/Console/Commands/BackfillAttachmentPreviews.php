<?php

namespace App\Console\Commands;

use App\Enums\PreviewStatus;
use App\Models\Attachment;
use App\Services\AttachmentPreviewService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Antrekan pratinjau PDF untuk lampiran Office lama (Tahap E). Idempoten: hanya lampiran (belum dihapus)
 * berekstensi `pratinjau.ekstensi` yang belum punya status pratinjau; `--ulang` juga mengantrekan ulang yang
 * gagal dan yang macet `menunggu` lebih dari satu jam (mis. antrean pernah dikosongkan). Yang `siap` tidak
 * pernah disentuh. Diproses per 200 baris.
 */
class BackfillAttachmentPreviews extends Command
{
    protected $signature = 'lampiran:pratinjau
        {--dry-run : Hanya hitung, tanpa mengubah apa pun}
        {--ulang : Ikut antrekan ulang pratinjau yang gagal atau macet menunggu}';

    protected $description = 'Antrekan pembuatan pratinjau PDF untuk lampiran Office yang sudah ada';

    public function handle(AttachmentPreviewService $previews): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $retry = (bool) $this->option('ulang');

        if (! $dryRun && ! config('pratinjau.aktif', true)) {
            $this->components->error('Pratinjau dimatikan (PRATINJAU_AKTIF=false).');

            return self::FAILURE;
        }

        $extensions = AttachmentPreviewService::extensions();

        if ($extensions === []) {
            $this->components->warn('Tidak ada ekstensi pratinjau yang dikonfigurasi.');

            return self::SUCCESS;
        }

        $query = Attachment::query()
            ->where(function (Builder $query) use ($extensions): void {
                foreach ($extensions as $extension) {
                    $query->orWhere('nama_asli', 'like', '%.'.$extension);
                }
            })
            ->where(function (Builder $query) use ($retry): void {
                $query->whereNull('pratinjau_status');

                if ($retry) {
                    $query->orWhere('pratinjau_status', PreviewStatus::Gagal->value)
                        ->orWhere(fn (Builder $query) => $query
                            ->where('pratinjau_status', PreviewStatus::Menunggu->value)
                            ->where('updated_at', '<', now()->subHour()));
                }
            });

        $count = 0;

        foreach ($query->lazyById(200) as $attachment) {
            if (! $previews->isConvertible($attachment)) {
                continue;
            }

            $count++;

            if (! $dryRun) {
                $previews->queue($attachment);
            }
        }

        $this->components->info($dryRun
            ? "Lampiran yang akan diantrekan: {$count} (dry run, tidak ada yang diubah)."
            : "Lampiran diantrekan untuk dibuat pratinjaunya: {$count}.");

        return self::SUCCESS;
    }
}
