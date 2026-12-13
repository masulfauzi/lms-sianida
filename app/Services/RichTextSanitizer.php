<?php

namespace App\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Sanitasi HTML teks berformat (isi materi, instruksi tugas, …) di server sebelum disimpan,
 * memakai symfony/html-sanitizer dengan daftar putih ketat yang cocok dengan editor Tiptap:
 * paragraf, judul h2–h4, tebal/miring/garis bawah/coret, kode, kutipan, daftar, garis, dan tautan
 * http/https/mailto. Atribut lain (style, on*, class, src, …) dan elemen lain (script, iframe, img,
 * form, svg, …) dibuang. Tautan selalu dibuka di tab baru dengan rel="noopener noreferrer nofollow".
 */
class RichTextSanitizer
{
    public const int MAX_LENGTH = 200_000;

    protected HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks(false)
            ->allowMediaSchemes([])
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('a', 'target', '_blank')
            ->withMaxInputLength(self::MAX_LENGTH)
            ->allowElement('a', ['href', 'title'])
            ->allowElement('ol', ['start']);

        foreach (['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'code', 'pre', 'blockquote', 'h2', 'h3', 'h4', 'ul', 'li', 'hr'] as $element) {
            $config = $config->allowElement($element);
        }

        // Judul h1 dan pembungkus umum: tag dibuang, isinya dipertahankan.
        foreach (['h1', 'h5', 'h6', 'div', 'span', 'section', 'article', 'font', 'small', 'mark', 'sub', 'sup'] as $element) {
            $config = $config->blockElement($element);
        }

        $this->sanitizer = new HtmlSanitizer($config);
    }

    public function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        return trim($this->sanitizer->sanitize($html));
    }

    /**
     * Apakah HTML (sesudah sanitasi) tidak berisi teks yang terlihat.
     */
    public function isBlank(?string $html): bool
    {
        $text = html_entity_decode(strip_tags($this->sanitize($html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(str_replace("\u{00A0}", ' ', $text)) === '';
    }
}
