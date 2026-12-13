<?php

namespace App\Http\Modules\Tugas\Requests;

use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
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
 * Buat (route tugas.store, {section}) dan ubah (tugas.update, {assignment}) tugas.
 * Waktu dikirim browser sebagai ISO 8601 (UTC). Urutan waktu yang diisi wajib:
 * dibuka_pada < tenggat < batas_terlambat.
 */
class AssignmentRequest extends FormRequest
{
    public const int MAX_NILAI_MAKS = 1000;

    /**
     * Otorisasi sebelum validasi: course/tugas tidak terlihat dijawab 404, tidak dikelola 403.
     */
    public function authorize(): Response
    {
        $assignment = $this->route('assignment');
        $section = $this->route('section');

        return match (true) {
            $assignment instanceof Assignment => Gate::inspect('update', $assignment),
            $section instanceof CourseSection => Gate::inspect('create', [Assignment::class, $section]),
            default => Response::denyAsNotFound(),
        };
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var list<string> $ekstensi */
        $ekstensi = config('lampiran.ekstensi', []);
        $bolehTerlambat = $this->boolean('boleh_terlambat');

        return [
            'judul' => ['required', 'string', 'max:200'],
            'instruksi' => ['nullable', 'string', 'max:'.RichTextSanitizer::MAX_LENGTH],
            'cara_kumpul' => ['required', Rule::enum(CaraKumpul::class)],
            'dibuka_pada' => ['nullable', 'date'],
            'tenggat' => [
                $bolehTerlambat ? 'required' : 'nullable',
                'date',
                ...($this->filled('dibuka_pada') ? ['after:dibuka_pada'] : []),
            ],
            'boleh_terlambat' => ['sometimes', 'boolean'],
            'batas_terlambat' => $bolehTerlambat
                ? ['nullable', 'date', ...($this->filled('tenggat') ? ['after:tenggat'] : [])]
                : ['nullable', 'date'],
            'nilai_maks' => ['required', 'integer', 'min:1', 'max:'.self::MAX_NILAI_MAKS],
            'jenis_file' => ['nullable', 'array'],
            'jenis_file.*' => ['string', 'distinct', Rule::in($ekstensi)],
            'maks_file' => ['nullable', 'integer', 'min:1', 'max:'.AttachmentService::maxFilesPerUpload()],
            'terbit' => ['sometimes', 'boolean'],
            'berkas' => ['nullable', 'array', 'max:'.AttachmentService::maxFilesPerUpload()],
            'berkas.*' => AttachmentService::fileRules(),
        ];
    }

    /**
     * Nilai maksimum tidak boleh di bawah nilai yang sudah diberikan.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $assignment = $this->route('assignment');

                if (! $assignment instanceof Assignment || $validator->errors()->has('nilai_maks')) {
                    return;
                }

                $highest = Submission::query()->where('assignment_id', $assignment->id)->max('nilai');

                if ($highest !== null && (float) $highest > $this->integer('nilai_maks')) {
                    $validator->errors()->add('nilai_maks', 'Nilai maksimum tidak boleh di bawah nilai tertinggi yang sudah diberikan ('.rtrim(rtrim((string) $highest, '0'), '.').').');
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
            'instruksi' => 'instruksi',
            'cara_kumpul' => 'cara pengumpulan',
            'dibuka_pada' => 'waktu dibuka',
            'tenggat' => 'tenggat',
            'boleh_terlambat' => 'boleh terlambat',
            'batas_terlambat' => 'batas terlambat',
            'nilai_maks' => 'nilai maksimum',
            'jenis_file' => 'jenis berkas',
            'jenis_file.*' => 'jenis berkas',
            'maks_file' => 'jumlah berkas maksimum',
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
            'tenggat.after' => 'Tenggat harus setelah waktu dibuka.',
            'tenggat.required' => 'Isi tenggat bila tugas boleh terlambat.',
            'batas_terlambat.after' => 'Batas terlambat harus setelah tenggat.',
            'berkas.max' => 'Paling banyak :max berkas sekali unggah.',
        ];
    }
}
