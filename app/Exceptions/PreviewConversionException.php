<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Konversi pratinjau gagal. Pesannya berbahasa Indonesia dan aman ditampilkan ke pengguna (disimpan di
 * `attachments.pratinjau_error`). `retryable` = kegagalan sementara (koneksi, batas waktu, HTTP 5xx/429)
 * yang layak dicoba lagi dengan jeda.
 */
class PreviewConversionException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }

    public static function temporary(string $message): self
    {
        return new self($message, true);
    }

    public static function permanent(string $message): self
    {
        return new self($message, false);
    }
}
