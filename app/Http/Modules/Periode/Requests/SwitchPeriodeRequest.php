<?php

namespace App\Http\Modules\Periode\Requests;

use App\Http\Modules\Periode\Models\TahunAjaran;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pindah periode aktif di sesi. Otorisasi (403) diperiksa sebelum validasi.
 */
class SwitchPeriodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('switch', TahunAjaran::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tahun_ajaran_id' => [
                'required', 'string', 'uuid',
                Rule::exists(TahunAjaran::class, 'id')->withoutTrashed(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tahun_ajaran_id.exists' => 'Tahun ajaran tidak ditemukan atau sudah dihapus.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['tahun_ajaran_id' => 'tahun ajaran'];
    }
}
