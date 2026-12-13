<?php

namespace App\Http\Modules\Pengguna\Requests;

use App\Enums\Role;
use App\Http\Modules\Pengguna\Rules\EmailNotHeldByDeletedUser;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target instanceof User && ($this->user()?->can('update', $target) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->withoutTrashed()->ignore($target->id), new EmailNotHeldByDeletedUser($target->id)],
            // Kosongkan bila kata sandi tidak diubah.
            'password' => ['nullable', 'string', Password::default(), 'confirmed'],
            'roles' => ['present', 'array'],
            'roles.*' => ['string', 'distinct', Rule::in(Role::values())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'email' => 'email',
            'password' => 'kata sandi',
            'roles' => 'peran',
            'roles.*' => 'peran',
        ];
    }
}
