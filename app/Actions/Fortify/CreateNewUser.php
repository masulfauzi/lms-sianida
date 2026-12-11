<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use LogicException;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        $role = self::registrationRole();

        return DB::transaction(function () use ($input, $role) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            if ($role) {
                $user->assignRole($role->value);
            }

            return $user;
        });
    }

    /**
     * Kebijakan pendaftaran mandiri: default TANPA peran (admin yang menetapkan peran).
     * Paling tinggi hanya "siswa"; admin/guru tidak pernah diberikan lewat pendaftaran.
     */
    public static function registrationRole(): ?Role
    {
        $configured = config('roles.registration_role');

        if ($configured === null || $configured === '') {
            return null;
        }

        if ($configured !== Role::Siswa->value) {
            throw new LogicException('roles.registration_role hanya boleh kosong atau "siswa".');
        }

        return Role::Siswa;
    }
}
