<?php

namespace App\Http\Modules\Materi\Services;

use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Models\MaterialView;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Catatan siswa membuka/menyelesaikan materi (`material_views`), idempoten:
 * satu baris aktif per (materi, siswa). Bila hanya ada baris terhapus, baris itu dipulihkan
 * (bukan membuat baris baru). Dua permintaan bersamaan ditangani lewat index unik-aktif.
 */
class MaterialViewService
{
    /**
     * Catat materi dibuka: pertama_dibuka diisi sekali, terakhir_dibuka diperbarui setiap kali.
     */
    public function recordOpen(Material $material, User $user): MaterialView
    {
        return $this->upsert($material, $user, function (MaterialView $view) {
            $now = now();
            $view->pertama_dibuka ??= $now;
            $view->terakhir_dibuka = $now;
        });
    }

    /**
     * "Tandai selesai" (bisa dibatalkan). Menandai selesai juga dihitung sebagai membuka.
     */
    public function setCompleted(Material $material, User $user, bool $selesai): MaterialView
    {
        return $this->upsert($material, $user, function (MaterialView $view) use ($selesai) {
            $now = now();
            $view->pertama_dibuka ??= $now;
            $view->terakhir_dibuka ??= $now;
            $view->selesai_pada = $selesai ? ($view->selesai_pada ?? $now) : null;
        });
    }

    public function find(Material $material, User $user): ?MaterialView
    {
        return MaterialView::query()->where('material_id', $material->id)->where('user_id', $user->id)->first();
    }

    /**
     * @param  callable(MaterialView): void  $apply
     */
    protected function upsert(Material $material, User $user, callable $apply): MaterialView
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($material, $user, $apply) {
                    $view = MaterialView::withTrashed()
                        ->where('material_id', $material->id)
                        ->where('user_id', $user->id)
                        ->orderByRaw('deleted_at is null desc')
                        ->latest('deleted_at')
                        ->lockForUpdate()
                        ->first();

                    if ($view === null) {
                        $view = new MaterialView;
                        $view->forceFill(['material_id' => $material->id, 'user_id' => $user->id]);
                    } elseif ($view->trashed()) {
                        $view->restore();
                    }

                    $apply($view);
                    $view->save();

                    return $view;
                });
            } catch (UniqueConstraintViolationException $e) {
                // Permintaan lain baru saja membuat baris aktif: ulangi, kali ini memperbarui baris itu.
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }
}
