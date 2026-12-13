<?php

namespace App\Http\Modules\Periode\Database\Seeders;

use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use Illuminate\Database\Seeder;

/**
 * Seeder wajib (dijalankan DatabaseSeeder lewat "seeders" di module.json) agar database baru
 * langsung punya tahun ajaran default. Idempoten dan aman untuk produksi:
 *
 * - membuat 2026/2027 dan 2025/2026 hanya bila nama itu belum pernah ada (termasuk yang
 *   sudah dihapus: data yang sengaja dihapus admin tidak dibuat ulang atau dipulihkan);
 * - menjadikan 2026/2027 default hanya bila belum ada default sama sekali;
 * - tidak pernah mengubah default yang sudah ada.
 *
 * Manual: php artisan db:seed --class="App\Http\Modules\Periode\Database\Seeders\TahunAjaranSeeder"
 */
class TahunAjaranSeeder extends Seeder
{
    public function run(TahunAjaranService $service): void
    {
        $utama = $this->ensure('2026/2027', '2026-07-01', '2027-06-30');
        $this->ensure('2025/2026', '2025-07-01', '2026-06-30');

        if ($service->default() === null && $utama !== null) {
            $service->setDefault($utama);
        }
    }

    /**
     * Tahun ajaran aktif bernama $nama; null bila nama itu hanya ada sebagai data terhapus.
     */
    protected function ensure(string $nama, string $mulai, string $selesai): ?TahunAjaran
    {
        $existing = TahunAjaran::withTrashed()->where('nama', $nama)->orderBy('deleted_at')->first();

        if ($existing) {
            return $existing->trashed() ? null : $existing;
        }

        return TahunAjaran::create(['nama' => $nama, 'mulai' => $mulai, 'selesai' => $selesai]);
    }
}
