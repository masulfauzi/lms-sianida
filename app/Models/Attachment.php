<?php

namespace App\Models;

use App\Models\Concerns\IsDomainModel;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Lampiran (core, polimorfik UUID). Dibuat lewat App\Services\AttachmentService, bukan langsung.
 *
 * Berkas tetap di disk saat soft delete; dihapus dari disk hanya saat hapus permanen (forceDelete).
 * `path` dan `disk` tidak pernah dikirim ke browser.
 *
 * @property string $id
 * @property string $attachable_type
 * @property string $attachable_id
 * @property string $disk
 * @property string $path
 * @property string $nama_asli
 * @property string $mime
 * @property int $ukuran
 * @property string $diunggah_oleh
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Model|null $attachable
 */
#[Table('attachments')]
class Attachment extends Model
{
    use IsDomainModel;

    protected $hidden = ['disk', 'path'];

    protected static function booted(): void
    {
        static::forceDeleted(function (Attachment $attachment) {
            Storage::disk($attachment->disk)->delete($attachment->path);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ukuran' => 'integer'];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diunggah_oleh');
    }

    /**
     * Bentuk data untuk halaman Inertia (materi, tugas, jawaban). Path dan disk tidak pernah dikirim;
     * berkas hanya diakses lewat route `lampiran.unduh`.
     *
     * @return array{id: string, nama_asli: string, mime: string, ukuran: int, inline: bool, url: string}
     */
    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'nama_asli' => $this->nama_asli,
            'mime' => $this->mime,
            'ukuran' => $this->ukuran,
            'inline' => $this->isInline(),
            'url' => route('lampiran.unduh', $this, false),
        ];
    }

    /**
     * Ditampilkan langsung di browser (PDF dan gambar); selain itu selalu diunduh.
     */
    public function isInline(): bool
    {
        /** @var list<string> $inline */
        $inline = config('lampiran.inline', []);

        return in_array($this->mime, $inline, true);
    }
}
