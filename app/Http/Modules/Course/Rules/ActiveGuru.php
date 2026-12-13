<?php

namespace App\Http\Modules\Course\Rules;

use App\Enums\Role;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Guru pengampu yang dipilih admin: akun berperan guru, belum dihapus, dan tidak dinonaktifkan.
 */
class ActiveGuru implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ok = is_string($value) && User::query()->active()->whereKey($value)->role(Role::Guru->value)->exists();

        if (! $ok) {
            $fail('Guru yang dipilih tidak valid (harus akun guru yang aktif).');
        }
    }
}
