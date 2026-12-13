<?php

namespace App\Http\Modules\Periode\Models;

use App\Http\Modules\Periode\Database\Factories\TahunAjaranFactory;
use App\Models\Concerns\IsDomainModel;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Tahun ajaran (periode). Modul lain memakai Services\PeriodeAktif / TahunAjaranService,
 * bukan model ini langsung (kecuali foreign key `tahun_ajaran_id`).
 *
 * @property string $id
 * @property string $nama
 * @property CarbonInterface $mulai
 * @property CarbonInterface $selesai
 * @property bool $is_default
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 */
#[Table('tahun_ajaran')]
#[Fillable(['nama', 'mulai', 'selesai'])]
#[Hidden(['default_marker'])]
#[UseFactory(TahunAjaranFactory::class)]
class TahunAjaran extends Model
{
    /** @use HasFactory<TahunAjaranFactory> */
    use HasFactory, IsDomainModel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mulai' => 'date',
            'selesai' => 'date',
            'is_default' => 'boolean',
        ];
    }

    /**
     * Turunan milik modul ini yang ikut di-soft-delete dan dipulihkan bersama tahun ajaran.
     * Modul hilir (mis. Course) tidak ditulis di sini agar Periode tidak bergantung padanya;
     * mereka mendaftar lewat TahunAjaranService::registerChildren() (lihat CourseServiceProvider).
     *
     * @return list<string>
     */
    public function cascadeSoftDeletes(): array
    {
        return [];
    }

    /**
     * @param  Builder<self>  $query
     */
    protected function scopeDefault(Builder $query): void
    {
        $query->where('is_default', true);
    }

    /**
     * @return array{id: string, nama: string, is_default: bool}
     */
    public function toSummary(): array
    {
        return ['id' => $this->id, 'nama' => $this->nama, 'is_default' => $this->is_default];
    }
}
