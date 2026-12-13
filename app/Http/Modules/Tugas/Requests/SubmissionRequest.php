<?php

namespace App\Http\Modules\Tugas\Requests;

use App\Http\Modules\Tugas\Models\Assignment;
use App\Services\AttachmentService;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Siswa menyimpan draf atau mengumpulkan jawaban. Selain aturan lampiran global, ekstensi berkas
 * dibatasi jenis_file tugas. Jendela waktu, status, dan jumlah berkas diperiksa SubmissionService.
 */
class SubmissionRequest extends FormRequest
{
    public const int MAX_TEXT = 50_000;

    public function authorize(): Response
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof Assignment ? Gate::inspect('submit', $assignment) : Response::denyAsNotFound();
    }

    protected function assignment(): Assignment
    {
        /** @var Assignment */
        return $this->route('assignment');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $cara = $this->assignment()->cara_kumpul;
        $allowed = $this->assignment()->allowedExtensions();

        return [
            'kumpul' => ['required', 'boolean'],
            'jawaban_teks' => $cara->acceptsText() ? ['nullable', 'string', 'max:'.self::MAX_TEXT] : ['prohibited'],
            'hapus_berkas' => $cara->acceptsFiles() ? ['nullable', 'array'] : ['prohibited'],
            'hapus_berkas.*' => ['uuid'],
            'berkas' => $cara->acceptsFiles()
                ? ['nullable', 'array', 'max:'.AttachmentService::maxFilesPerUpload()]
                : ['prohibited'],
            'berkas.*' => [
                ...AttachmentService::fileRules(),
                function (string $attribute, mixed $value, Closure $fail) use ($allowed) {
                    if ($value instanceof UploadedFile && ! in_array(strtolower($value->getClientOriginalExtension()), $allowed, true)) {
                        $fail('Jenis berkas untuk tugas ini: '.implode(', ', $allowed).'.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['jawaban_teks' => 'jawaban', 'berkas' => 'berkas', 'berkas.*' => 'berkas'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'jawaban_teks.prohibited' => 'Tugas ini tidak menerima jawaban teks.',
            'berkas.prohibited' => 'Tugas ini tidak menerima berkas.',
            'hapus_berkas.prohibited' => 'Tugas ini tidak menerima berkas.',
            'berkas.max' => 'Paling banyak :max berkas sekali unggah.',
        ];
    }
}
