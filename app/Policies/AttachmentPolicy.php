<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Unduh lampiran diotorisasi per pemilik (attachable): policy model pemilik wajib punya ability
 * `downloadAttachments` (mis. MaterialPolicy: boleh melihat materi itu). Pemilik terhapus, tidak
 * terdaftar, atau tidak boleh dilihat dijawab 404 agar keberadaan berkas tidak bocor.
 */
class AttachmentPolicy
{
    public function download(User $user, Attachment $attachment): Response
    {
        $attachable = $attachment->attachable;

        if ($attachable === null) {
            return Response::denyAsNotFound();
        }

        return Gate::forUser($user)->allows('downloadAttachments', $attachable)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
