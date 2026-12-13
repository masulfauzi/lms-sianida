<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Services\AttachmentService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function __construct(protected AttachmentService $attachments) {}

    public function download(Attachment $attachment): StreamedResponse
    {
        Gate::authorize('download', $attachment);

        return $this->attachments->download($attachment);
    }
}
