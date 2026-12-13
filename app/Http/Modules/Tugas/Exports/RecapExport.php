<?php

namespace App\Http\Modules\Tugas\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

/**
 * Buku kerja rekap nilai course: sheet "Nilai" dan "Status" (dibangun RecapExportService).
 */
class RecapExport implements Export, WithMultipleSheets, WithProperties
{
    /**
     * @param  list<RecapSheet>  $sheets
     */
    public function __construct(protected string $title, protected array $sheets) {}

    /**
     * @return list<RecapSheet>
     */
    public function sheets(): array
    {
        return $this->sheets;
    }

    /**
     * @return array<string, mixed>
     */
    public function properties(): array
    {
        return [
            'creator' => 'LMS Skanida',
            'lastModifiedBy' => 'LMS Skanida',
            'title' => RecapSheet::safeText($this->title),
        ];
    }
}
