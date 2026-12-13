<?php

namespace App\Http\Modules\Materi\Support;

use App\Http\Modules\Materi\Models\Material;
use App\Models\Attachment;

/**
 * Bentuk data materi untuk halaman Inertia. Path dan disk lampiran tidak pernah dikirim;
 * berkas hanya diakses lewat route `lampiran.unduh`.
 */
final class MaterialPresenter
{
    /**
     * Butuh relasi attachments sudah dimuat.
     *
     * @return array<string, mixed>
     */
    public static function detail(Material $material): array
    {
        return [
            'id' => $material->id,
            'section_id' => $material->section_id,
            'judul' => $material->judul,
            'jenis' => $material->jenis->value,
            'jenis_label' => $material->jenis->label(),
            'isi' => $material->isi,
            'url' => $material->url,
            'embed_url' => VideoEmbed::fromUrl($material->url),
            'terbit' => $material->terbit,
            'updated_at' => $material->updated_at?->toIso8601String(),
            'lampiran' => $material->attachments
                ->sortBy('created_at')
                ->map(fn (Attachment $a) => self::attachment($a))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array{id: string, nama_asli: string, mime: string, ukuran: int, inline: bool, url: string}
     */
    public static function attachment(Attachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'nama_asli' => $attachment->nama_asli,
            'mime' => $attachment->mime,
            'ukuran' => $attachment->ukuran,
            'inline' => $attachment->isInline(),
            'url' => route('lampiran.unduh', $attachment, false),
        ];
    }
}
