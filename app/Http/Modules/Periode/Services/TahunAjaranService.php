<?php

namespace App\Http\Modules\Periode\Services;

use App\Http\Modules\Periode\Models\TahunAjaran;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Logika bisnis tahun ajaran. Invarian: di antara data aktif selalu tepat satu default
 * (bila ada data), dijaga di sini dalam transaksi dan di database lewat index unik
 * `default_marker` (paling banyak satu default aktif).
 */
class TahunAjaranService
{
    /**
     * Titik daftar untuk modul hilir yang punya data per tahun ajaran (mis. Course):
     * relasi `$relation` ditambahkan ke TahunAjaran dan ikut soft delete/pulih berantai.
     * Dengan begini dependensi tetap satu arah (modul hilir -> Periode); Periode tidak
     * mengimpor kelas modul hilir. Dipanggil dari service provider modul hilir.
     *
     * @template TRelated of Model
     *
     * @param  Closure(TahunAjaran): HasMany<TRelated, TahunAjaran>  $resolver
     */
    public static function registerChildren(string $relation, Closure $resolver): void
    {
        TahunAjaran::resolveRelationUsing($relation, $resolver);
        TahunAjaran::cascadeSoftDeletesTo($relation);
    }

    /**
     * @return LengthAwarePaginator<int, TahunAjaran>
     */
    public function paginate(bool $trashed = false, int $perPage = 15): LengthAwarePaginator
    {
        return TahunAjaran::query()
            ->when($trashed, fn ($query) => $query->onlyTrashed())
            ->orderByDesc('mulai')
            ->orderByDesc('nama')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Tahun ajaran default (aktif), atau null bila belum ada.
     */
    public function default(): ?TahunAjaran
    {
        return TahunAjaran::query()->default()->first();
    }

    /**
     * Tahun ajaran aktif (belum dihapus) berdasarkan id.
     */
    public function find(string $id): ?TahunAjaran
    {
        return TahunAjaran::query()->find($id);
    }

    /**
     * Semua tahun ajaran aktif, terbaru dulu; hanya kolom yang dibutuhkan pemilih periode.
     *
     * @return Collection<int, TahunAjaran>
     */
    public function options(): Collection
    {
        return TahunAjaran::query()
            ->orderByDesc('mulai')
            ->orderByDesc('nama')
            ->get(['id', 'nama', 'is_default']);
    }

    /**
     * Tahun ajaran pertama otomatis menjadi default agar selalu ada tepat satu default.
     *
     * @param  array{nama: string, mulai: string, selesai: string, is_default?: bool}  $data
     */
    public function create(array $data): TahunAjaran
    {
        return DB::transaction(function () use ($data) {
            $tahunAjaran = TahunAjaran::create([
                'nama' => $data['nama'],
                'mulai' => $data['mulai'],
                'selesai' => $data['selesai'],
            ]);

            $hasDefault = TahunAjaran::query()->default()->lockForUpdate()->exists();

            if (($data['is_default'] ?? false) || ! $hasDefault) {
                $this->setDefault($tahunAjaran);
            }

            return $tahunAjaran->refresh();
        });
    }

    /**
     * @param  array{nama: string, mulai: string, selesai: string}  $data
     */
    public function update(TahunAjaran $tahunAjaran, array $data): TahunAjaran
    {
        $tahunAjaran->update([
            'nama' => $data['nama'],
            'mulai' => $data['mulai'],
            'selesai' => $data['selesai'],
        ]);

        return $tahunAjaran;
    }

    /**
     * Jadikan default: default lama dilepas lebih dulu, lalu yang baru dipasang, dalam satu transaksi.
     *
     * @throws ValidationException bila tahun ajaran sudah dihapus.
     */
    public function setDefault(TahunAjaran $tahunAjaran): void
    {
        DB::transaction(function () use ($tahunAjaran) {
            // Kunci semua baris aktif agar dua admin tidak memasang default bersamaan.
            TahunAjaran::query()->lockForUpdate()->pluck('id');

            $fresh = TahunAjaran::withTrashed()->whereKey($tahunAjaran->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->trashed()) {
                throw ValidationException::withMessages([
                    'tahun_ajaran' => "Tahun ajaran {$fresh->nama} sudah dihapus dan tidak bisa dijadikan default.",
                ]);
            }

            TahunAjaran::query()
                ->default()
                ->whereKeyNot($fresh->getKey())
                ->update(['is_default' => false]);

            if (! $fresh->is_default) {
                $fresh->forceFill(['is_default' => true])->save();
            }

            $tahunAjaran->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /**
     * Soft delete (berantai ke turunan lewat cascadeSoftDeletes()).
     *
     * @throws ValidationException bila tahun ajaran ini default.
     */
    public function delete(TahunAjaran $tahunAjaran): void
    {
        DB::transaction(function () use ($tahunAjaran) {
            $fresh = TahunAjaran::query()->whereKey($tahunAjaran->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->is_default) {
                throw ValidationException::withMessages([
                    'tahun_ajaran' => "Tahun ajaran {$fresh->nama} adalah default dan tidak bisa dihapus. Jadikan tahun ajaran lain sebagai default terlebih dahulu.",
                ]);
            }

            $fresh->delete();
            $tahunAjaran->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /**
     * Pulihkan tahun ajaran (bukan sebagai default) beserta turunan yang terhapus bersamanya.
     *
     * @throws ValidationException bila namanya kini dipakai tahun ajaran aktif lain.
     */
    public function restore(TahunAjaran $tahunAjaran): void
    {
        DB::transaction(function () use ($tahunAjaran) {
            $taken = TahunAjaran::query()
                ->where('nama', $tahunAjaran->nama)
                ->whereKeyNot($tahunAjaran->getKey())
                ->lockForUpdate()
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'tahun_ajaran' => "Tahun ajaran {$tahunAjaran->nama} sudah ada. Hapus atau ubah nama tahun ajaran aktif itu terlebih dahulu.",
                ]);
            }

            // Default tidak pernah terhapus, tetapi tetap pastikan agar tidak ada dua default.
            $tahunAjaran->forceFill(['is_default' => false]);
            $tahunAjaran->restore();
        });
    }
}
