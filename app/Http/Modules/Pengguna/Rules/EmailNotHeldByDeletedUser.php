<?php

namespace App\Http\Modules\Pengguna\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Database mengizinkan email yang sama dengan akun terhapus (unik hanya di antara data aktif),
 * tetapi sesuai docs/RENCANA-LMS.md data lama dipulihkan, bukan dibuat baris baru. Karena itu
 * admin diarahkan untuk memulihkan akun lama alih-alih membuat akun kedua dengan email yang sama.
 */
class EmailNotHeldByDeletedUser implements ValidationRule
{
    public function __construct(protected ?string $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $held = User::onlyTrashed()
            ->where('email', $value)
            ->when($this->ignoreId !== null, fn ($query) => $query->whereKeyNot($this->ignoreId))
            ->exists();

        if ($held) {
            $fail('Email ini milik pengguna yang sudah dihapus. Pulihkan akun tersebut dari daftar "Terhapus".');
        }
    }
}
