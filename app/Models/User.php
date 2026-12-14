<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\IsDomainModel;
use App\Support\Database\UniqueActive;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string|null $username username Sianida (hanya akun SSO)
 * @property string|null $sianida_user_id id users di Sianida; terisi = akun SSO (siswa/guru)
 * @property string|null $nis
 * @property string|null $nisn
 * @property string|null $nip
 * @property Carbon|null $sianida_synced_at terakhir berhasil diverifikasi Sianida
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $deactivated_at
 * @property array<string, bool>|null $notification_preferences jenis notifikasi yang dimatikan (false)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'notification_preferences', UniqueActive::COLUMN])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, IsDomainModel, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Akun yang di-soft-delete langsung kehilangan semua sesi dan token "ingat saya".
     * (Login baru sudah ditolak karena user provider tidak menemukan akun terhapus.)
     */
    protected static function booted(): void
    {
        static::softDeleted(function (User $user) {
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table((string) config('session.table', 'sessions'))
                    ->where('user_id', $user->getKey())
                    ->delete();
            }

            $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'sianida_synced_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /**
     * Akun siswa/guru yang kredensialnya dikelola Sianida (tanpa password lokal yang dipakai).
     */
    public function isSianidaAccount(): bool
    {
        return $this->sianida_user_id !== null;
    }

    /**
     * Akun SSO tidak memakai kata sandi LMS, sehingga tautan reset tidak dikirim
     * (emailnya bisa berupa alamat pengganti yang tidak bisa dikirimi).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        if ($this->isSianidaAccount()) {
            return;
        }

        parent::sendPasswordResetNotification($token);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::Admin->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    protected function scopeActive(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }
}
