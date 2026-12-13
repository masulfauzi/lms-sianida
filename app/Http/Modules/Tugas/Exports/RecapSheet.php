<?php

namespace App\Http\Modules\Tugas\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Satu sheet rekap: blok kepala (judul, course, tahun ajaran, guru, waktu ekspor), baris kosong,
 * baris judul tabel (dibekukan bersama kolom No/Nama/Email), lalu satu baris per siswa.
 *
 * Semua teks ditulis sebagai string eksplisit (tidak pernah ditafsirkan sebagai rumus) dan teks yang
 * diawali karakter rumus dinetralkan (safeText), sehingga tetap aman bila disalin atau disimpan ulang
 * sebagai CSV. Angka (nilai, rata-rata, nomor) ditulis sebagai angka (format General).
 */
class RecapSheet implements FromArray, WithColumnWidths, WithCustomValueBinder, WithFreezePane, WithStrictNullComparison, WithStyles, WithTitle
{
    /** Baris judul tabel (1-based); blok kepala di atasnya. */
    public const int TABLE_HEADER_ROW = 7;

    /** Jumlah kolom identitas siswa (No, Nama, Email). */
    protected const int IDENTITY_COLUMNS = 3;

    /**
     * @param  list<array{0: string, 1: string}>  $meta  baris kepala: [label, nilai]
     * @param  list<string>  $headings  judul kolom tabel
     * @param  list<list<int|float|string|null>>  $rows  baris data
     */
    public function __construct(
        protected string $title,
        protected string $heading,
        protected array $meta,
        protected array $headings,
        protected array $rows,
    ) {}

    /**
     * Netralkan teks dari pengguna yang diawali karakter rumus (= + - @, tab, CR, LF) dengan awalan
     * petik tunggal, sesuai anjuran OWASP untuk CSV/formula injection.
     */
    public static function safeText(string $value): string
    {
        return preg_match('/^[=+\-@\t\r\n]/', $value) === 1 ? "'".$value : $value;
    }

    public function title(): string
    {
        return $this->title;
    }

    /**
     * @return list<list<int|float|string|null>>
     */
    public function array(): array
    {
        $rows = [[$this->heading]];

        foreach ($this->meta as [$label, $value]) {
            $rows[] = [$label, null, $value];
        }

        while (count($rows) < self::TABLE_HEADER_ROW - 1) {
            $rows[] = [null];
        }

        return [...$rows, $this->headings, ...$this->rows];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit(self::safeText($value), DataType::TYPE_STRING);

            return true;
        }

        return (new DefaultValueBinder)->bindValue($cell, $value);
    }

    public function freezePane(): string
    {
        return Coordinate::stringFromColumnIndex(self::IDENTITY_COLUMNS + 1).(self::TABLE_HEADER_ROW + 1);
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        $widths = ['A' => 6, 'B' => 32, 'C' => 34];

        for ($i = self::IDENTITY_COLUMNS + 1; $i <= count($this->headings); $i++) {
            $widths[Coordinate::stringFromColumnIndex($i)] = 18;
        }

        return $widths;
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        foreach (array_keys($this->meta) as $i) {
            $sheet->mergeCells('A'.($i + 2).':B'.($i + 2));
        }

        $lastColumn = Coordinate::stringFromColumnIndex(max(count($this->headings), self::IDENTITY_COLUMNS));
        $header = 'A'.self::TABLE_HEADER_ROW.':'.$lastColumn.self::TABLE_HEADER_ROW;

        $styles = [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            $header => [
                'font' => ['bold' => true],
                'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_TOP],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E5E7EB']],
            ],
        ];

        foreach (array_keys($this->meta) as $i) {
            $styles['A'.($i + 2)] = ['font' => ['bold' => true]];
        }

        return $styles;
    }
}
