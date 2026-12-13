<?php

namespace App\Enums;

/**
 * Status pratinjau PDF lampiran (`attachments.pratinjau_status`). Null di database = tidak berlaku.
 */
enum PreviewStatus: string
{
    case Menunggu = 'menunggu';
    case Siap = 'siap';
    case Gagal = 'gagal';
}
