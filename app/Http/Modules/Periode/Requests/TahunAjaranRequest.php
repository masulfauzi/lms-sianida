<?php

namespace App\Http\Modules\Periode\Requests;

use App\Http\Modules\Periode\Models\TahunAjaran;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah dan ubah tahun ajaran. Default diatur lewat aksi terpisah (kecuali saat menambah).
 */
class TahunAjaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        $current = $this->current();

        return $current
            ? ($this->user()?->can('update', $current) ?? false)
            : ($this->user()?->can('create', TahunAjaran::class) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nama'))) {
            $this->merge(['nama' => preg_replace('/\s+/', '', $this->input('nama'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'nama' => [
                'required', 'string',
                'regex:/^\d{4}\/\d{4}$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    [$first, $second] = array_map('intval', explode('/', (string) $value) + [1 => '0']);

                    if ($second !== $first + 1) {
                        $fail('Tahun kedua pada nama harus satu tahun setelah tahun pertama, mis. 2026/2027.');
                    }
                },
                // Unik di antara data aktif, sama seperti index uniqueActive di migration.
                Rule::unique(TahunAjaran::class)->withoutTrashed()->ignore($this->current()?->id),
            ],
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['required', 'date_format:Y-m-d', 'after:mulai'],
        ];

        if (! $this->current()) {
            $rules['is_default'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.regex' => 'Format nama harus TTTT/TTTT, mis. 2026/2027.',
            'nama.unique' => 'Tahun ajaran dengan nama ini sudah ada.',
            'selesai.after' => 'Tanggal selesai harus setelah tanggal mulai.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nama' => 'nama',
            'mulai' => 'tanggal mulai',
            'selesai' => 'tanggal selesai',
            'is_default' => 'default',
        ];
    }

    protected function current(): ?TahunAjaran
    {
        $current = $this->route('tahunAjaran');

        return $current instanceof TahunAjaran ? $current : null;
    }
}
