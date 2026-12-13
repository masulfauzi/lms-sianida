<?php

namespace App\Http\Modules\Course\Requests;

use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Services\CourseMemberService;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AddMemberRequest extends FormRequest
{
    /**
     * Otorisasi sebelum validasi: course yang tidak terlihat dijawab 404, tidak dikelola 403.
     */
    public function authorize(): Response
    {
        $course = $this->route('course');

        return $course instanceof Course
            ? Gate::inspect('manageMembers', $course)
            : Response::denyAsNotFound();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'peran' => ['required', Rule::enum(MemberRole::class)],
            'user_id' => ['required', 'uuid', function (string $attribute, mixed $value, Closure $fail) {
                $peran = MemberRole::tryFrom($this->string('peran')->toString());

                if ($peran === null) {
                    return;
                }

                $eligible = is_string($value) && app(CourseMemberService::class)
                    ->eligibleUsers($peran)
                    ->whereKey($value)
                    ->exists();

                if (! $eligible) {
                    $fail("Akun harus berperan {$peran->label()}, aktif, dan belum dihapus.");
                }
            }],
        ];
    }

    public function peran(): MemberRole
    {
        return MemberRole::from($this->string('peran')->toString());
    }
}
