<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `nonaktif`: daftar jenis yang dimatikan; jenis lain yang relevan untuk peran pengguna dihidupkan.
 * (Daftar, bukan objek jenis => bool, karena kunci jenis memakai titik, mis. "tugas.baru".)
 */
class NotificationPreferencesRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $types = array_keys(app(NotificationService::class)->typesFor($user));

        return [
            'nonaktif' => ['nullable', 'array'],
            'nonaktif.*' => ['string', 'distinct', Rule::in($types)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nonaktif.*.in' => 'Jenis notifikasi tidak dikenal.',
        ];
    }

    /**
     * @return array<string, bool> jenis => aktif, untuk semua jenis yang relevan bagi pengguna
     */
    public function preferences(): array
    {
        /** @var User $user */
        $user = $this->user();
        /** @var list<string> $disabled */
        $disabled = (array) $this->validated('nonaktif', []);
        $result = [];

        foreach (array_keys(app(NotificationService::class)->typesFor($user)) as $type) {
            $result[$type] = ! in_array($type, $disabled, true);
        }

        return $result;
    }
}
