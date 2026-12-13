<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Model yang punya lampiran (materi, tugas, jawaban). Model wajib didaftarkan ke morph map lewat
 * AttachmentService::registerAttachable() dan policy-nya wajib punya ability `downloadAttachments`
 * (dipakai route unduh core). Tambahkan 'attachments' ke cascadeSoftDeletes() agar lampiran ikut
 * soft delete/pulih bersama induknya.
 *
 * @mixin Model
 */
trait HasAttachments
{
    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
