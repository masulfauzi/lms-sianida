<?php

namespace App\Http\Modules\Course\Support;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Berkas yang sudah ditulis selama satu percobaan salin course. Bila transaksi database gagal, semua berkas
 * ini dihapus (kompensasi) sehingga tidak ada berkas yatim.
 */
final class CopiedFiles
{
    /** @var list<array{disk: string, path: string}> */
    protected array $files = [];

    public function track(string $disk, string $path): void
    {
        $this->files[] = ['disk' => $disk, 'path' => $path];
    }

    /**
     * @return list<array{disk: string, path: string}>
     */
    public function all(): array
    {
        return $this->files;
    }

    /**
     * Hapus semua berkas yang tercatat. Kegagalan menghapus satu berkas dilaporkan ke log, tidak menghentikan
     * penghapusan berkas lain.
     */
    public function discard(): void
    {
        foreach ($this->files as $file) {
            try {
                Storage::disk($file['disk'])->delete($file['path']);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->files = [];
    }
}
