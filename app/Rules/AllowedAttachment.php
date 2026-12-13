<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Berkas lampiran yang diizinkan (config/lampiran.php):
 * ekstensi nama berkas ada di `lampiran.ekstensi`, ukuran paling besar `lampiran.maks_kb`, dan jenis
 * isi hasil deteksi server (finfo) cocok dengan `lampiran.mime` untuk ekstensi itu. Content-Type
 * dari browser diabaikan, sehingga mis. skrip yang diberi nama .pdf ditolak.
 */
class AllowedAttachment implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('Berkas :attribute gagal diunggah (mungkin terlalu besar).');

            return;
        }

        /** @var list<string> $allowed */
        $allowed = config('lampiran.ekstensi', []);
        $extension = strtolower($value->getClientOriginalExtension());

        if ($extension === '' || ! in_array($extension, $allowed, true)) {
            $fail('Jenis berkas :attribute tidak diizinkan. Gunakan: '.implode(', ', $allowed).'.');

            return;
        }

        $maxKb = (int) config('lampiran.maks_kb');

        if ($value->getSize() > $maxKb * 1024) {
            $fail('Ukuran berkas :attribute melebihi '.$this->humanSize($maxKb).'.');

            return;
        }

        /** @var list<string> $mimes */
        $mimes = config("lampiran.mime.{$extension}", []);
        $detected = (string) $value->getMimeType();

        if (! in_array(strtolower($detected), array_map('strtolower', $mimes), true)) {
            $fail('Isi berkas :attribute tidak sesuai dengan ekstensinya (.'.$extension.').');
        }
    }

    protected function humanSize(int $kb): string
    {
        return $kb >= 1024 ? rtrim(rtrim(number_format($kb / 1024, 1, ',', ''), '0'), ',').' MB' : $kb.' KB';
    }
}
