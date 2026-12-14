<?php

namespace App\Services\Sianida;

use RuntimeException;

/**
 * Sianida tidak bisa dihubungi atau membalas tidak semestinya (timeout, 5xx,
 * salah konfigurasi). Berbeda dengan kredensial ditolak.
 */
class SianidaUnavailableException extends RuntimeException {}
