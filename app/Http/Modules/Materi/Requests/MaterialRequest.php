<?php

namespace App\Http\Modules\Materi\Requests;

use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Materi\Enums\MaterialType;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Support\VideoEmbed;
use App\Services\AttachmentService;
use App\Services\RichTextSanitizer;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Buat (route materi.store, {section}) dan ubah (materi.update, {material}) materi.
 * Jenis hanya dipilih saat membuat; isi teks disanitasi di MaterialService.
 */
class MaterialRequest extends FormRequest
{
    /**
     * Otorisasi sebelum validasi: course/materi tidak terlihat dijawab 404, tidak dikelola 403.
     */
    public function authorize(): Response
    {
        $material = $this->route('material');
        $section = $this->route('section');

        return match (true) {
            $material instanceof Material => Gate::inspect('update', $material),
            $section instanceof CourseSection => Gate::inspect('create', [Material::class, $section]),
            default => Response::denyAsNotFound(),
        };
    }

    protected function jenis(): ?MaterialType
    {
        $material = $this->route('material');

        return $material instanceof Material ? $material->jenis : MaterialType::tryFrom($this->string('jenis')->toString());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $creating = ! $this->route('material') instanceof Material;
        $jenis = $this->jenis();

        return [
            'judul' => ['required', 'string', 'max:200'],
            'jenis' => $creating ? ['required', Rule::enum(MaterialType::class)] : ['prohibited'],
            'isi' => [$jenis === MaterialType::Teks ? 'required' : 'nullable', 'string', 'max:'.RichTextSanitizer::MAX_LENGTH],
            'url' => match ($jenis) {
                MaterialType::Tautan => ['required', 'string', 'max:2048', 'url:http,https'],
                MaterialType::Video => ['required', 'string', 'max:2048', 'url:http,https', function (string $attribute, mixed $value, Closure $fail) {
                    if (! is_string($value) || VideoEmbed::fromUrl($value) === null) {
                        $fail('Gunakan tautan video YouTube atau Vimeo.');
                    }
                }],
                default => ['nullable', 'prohibited'],
            },
            'terbit' => ['sometimes', 'boolean'],
            'berkas' => [
                $creating && $jenis === MaterialType::File ? 'required' : 'nullable',
                $jenis === MaterialType::File ? 'array' : 'prohibited',
                'max:'.AttachmentService::maxFilesPerUpload(),
            ],
            'berkas.*' => AttachmentService::fileRules(),
        ];
    }

    /**
     * Isi teks yang kosong setelah disanitasi (mis. hanya <script>) dianggap kosong.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->jenis() === MaterialType::Teks && ! $validator->errors()->has('isi')
                    && app(RichTextSanitizer::class)->isBlank($this->string('isi')->toString())) {
                    $validator->errors()->add('isi', 'Isi materi wajib diisi.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'judul' => 'judul',
            'jenis' => 'jenis',
            'isi' => 'isi',
            'url' => 'tautan',
            'berkas' => 'berkas',
            'berkas.*' => 'berkas',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'url.url' => 'Tautan harus diawali http:// atau https://.',
            'berkas.required' => 'Unggah minimal satu berkas.',
            'berkas.max' => 'Paling banyak :max berkas sekali unggah.',
            'jenis.prohibited' => 'Jenis materi tidak bisa diubah.',
            'url.prohibited' => 'Tautan hanya untuk materi berjenis tautan atau video.',
            'berkas.prohibited' => 'Berkas hanya untuk materi berjenis berkas.',
        ];
    }
}
