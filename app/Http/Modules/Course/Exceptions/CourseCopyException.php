<?php

namespace App\Http\Modules\Course\Exceptions;

use RuntimeException;

/**
 * Salin course gagal dengan alasan yang boleh ditampilkan ke pengguna (pesan berbahasa Indonesia).
 * Exception lain dilaporkan ke log dan pengguna menerima pesan umum.
 */
class CourseCopyException extends RuntimeException {}
