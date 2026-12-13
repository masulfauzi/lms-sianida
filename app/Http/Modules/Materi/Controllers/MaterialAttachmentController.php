<?php

namespace App\Http\Modules\Materi\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Requests\AttachmentUploadRequest;
use App\Http\Modules\Materi\Services\MaterialService;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Tambah/lepas berkas materi berjenis berkas. Lampiran diambil lewat route scoped
 * (materi/{material}/lampiran/{attachment}), sehingga lampiran milik materi lain menghasilkan 404.
 */
class MaterialAttachmentController extends Controller
{
    public function __construct(protected MaterialService $materials) {}

    public function store(AttachmentUploadRequest $request, Material $material): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var list<UploadedFile> $files */
        $files = array_values(array_filter((array) $request->file('berkas', []), fn ($f) => $f instanceof UploadedFile));

        $this->materials->addFiles($material, $actor, $files);

        Inertia::flash('toast', ['type' => 'success', 'message' => count($files).' berkas ditambahkan.']);

        return back();
    }

    public function destroy(Material $material, Attachment $attachment): RedirectResponse
    {
        Gate::authorize('update', $material);

        $this->materials->removeFile($material, $attachment);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Berkas {$attachment->nama_asli} dilepas."]);

        return back();
    }
}
