<?php

namespace App\Http\Modules\Materi\Models;

use App\Models\Concerns\IsDomainModel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Catatan siswa membuka dan menyelesaikan materi; satu baris aktif per (materi, siswa).
 * Ditulis hanya lewat Services\MaterialViewService.
 *
 * @property string $id
 * @property string $material_id
 * @property string $user_id
 * @property CarbonImmutable $pertama_dibuka
 * @property CarbonImmutable $terakhir_dibuka
 * @property CarbonImmutable|null $selesai_pada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Table('material_views')]
class MaterialView extends Model
{
    use IsDomainModel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pertama_dibuka' => 'datetime',
            'terakhir_dibuka' => 'datetime',
            'selesai_pada' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Material, $this>
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
