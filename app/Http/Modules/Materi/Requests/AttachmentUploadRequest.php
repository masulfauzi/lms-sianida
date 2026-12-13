<?php

namespace App\Http\Modules\Materi\Requests;

use App\Http\Modules\Materi\Models\Material;
use App\Services\AttachmentService;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Tambah berkas ke materi berjenis berkas.
 */
class AttachmentUploadRequest extends FormRequest
{
    public function authorize(): Response
    {
        $material = $this->route('material');

        return $material instanceof Material ? Gate::inspect('update', $material) : Response::denyAsNotFound();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'berkas' => ['required', 'array', 'min:1', 'max:'.AttachmentService::maxFilesPerUpload()],
            'berkas.*' => AttachmentService::fileRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['berkas' => 'berkas', 'berkas.*' => 'berkas'];
    }
}
