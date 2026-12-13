<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Services\AttachmentPreviewService;
use App\Services\AttachmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function __construct(
        protected AttachmentService $attachments,
        protected AttachmentPreviewService $previews,
    ) {}

    public function download(Attachment $attachment): StreamedResponse
    {
        Gate::authorize('download', $attachment);

        return $this->attachments->download($attachment);
    }

    /**
     * Pratinjau PDF berkas Office; hak akses sama persis dengan unduh berkas aslinya. 404 bila belum siap.
     */
    public function preview(Attachment $attachment): StreamedResponse
    {
        Gate::authorize('download', $attachment);

        return $this->previews->response($attachment) ?? abort(404);
    }

    /**
     * Status pratinjau (polling ringan dari penampil saat masih `menunggu`).
     */
    public function previewStatus(Attachment $attachment): JsonResponse
    {
        Gate::authorize('download', $attachment);

        return response()
            ->json(['pratinjau' => $this->previews->state($attachment)])
            ->header('Cache-Control', 'private, no-store');
    }
}
