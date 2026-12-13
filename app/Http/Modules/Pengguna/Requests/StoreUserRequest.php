<?php

namespace App\Http\Modules\Pengguna\Requests;

use App\Concerns\PasswordValidationRules;
use App\Enums\Role;
use App\Http\Modules\Pengguna\Rules\EmailNotHeldByDeletedUser;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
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
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->withoutTrashed(), new EmailNotHeldByDeletedUser],
            'password' => $this->passwordRules(),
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
