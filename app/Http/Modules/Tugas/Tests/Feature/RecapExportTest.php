<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Exports\RecapSheet;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unduh Excel rekap nilai (docs/RENCANA-FITUR-2.md, Tahap A): otorisasi, isi sheet Nilai dan Status
 * dibaca ulang dengan phpspreadsheet, formula injection, dan course kosong.
 */
class RecapExportTest extends TugasTestCase
{
    /** Baris pertama data siswa (di bawah baris judul tabel). */
    protected const int FIRST = RecapSheet::TABLE_HEADER_ROW + 1;

    protected User $guru;

    /** @var list<User> */
    protected array $siswa;

    protected Course $course;

    protected CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru(['name' => 'Bu Guru']);
        $this->siswa = [
            $this->siswa(['name' => 'Ani', 'email' => 'ani@example.test']),
            $this->siswa(['name' => 'Budi', 'email' => 'budi@example.test']),
            $this->siswa(['name' => 'Citra', 'email' => 'citra@example.test']),
        ];
        $this->course = $this->course($this->guru, $this->siswa, attributes: ['nama' => 'Matematika X', 'kode' => 'MTK-10']);
        $this->section = $this->section($this->course);
    }

    protected function grade(mixed $assignment, User $siswa, float $nilai): void
    {
        $this->actingAs($this->guru)
            ->put(route('tugas.nilai', ['assignment' => $assignment, 'siswa' => $siswa]), ['nilai' => $nilai])
            ->assertSessionHasNoErrors();
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    protected function workbook(TestResponse $response): Spreadsheet
    {
        $response->assertOk();
        $base = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $base);

        return IOFactory::createReader('Xlsx')->load($base->getFile()->getPathname());
    }

    /**
     * Nilai sel pada satu baris mulai kolom A.
     *
     * @return list<mixed>
     */
    protected function rowValues(Worksheet $sheet, int $row, int $columns): array
    {
        $values = [];

        for ($c = 1; $c <= $columns; $c++) {
            $values[] = $sheet->getCell([$c, $row])->getValue();
        }

        return $values;
    }

    public function test_siswa_other_guru_and_guests_cannot_download(): void
    {
        $url = route('tugas.rekap.excel', $this->course);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->siswa[0])->get($url)->assertForbidden();

        $other = $this->guru();
        $this->course($other);
        $this->actingAs($other)->get($url)->assertNotFound();
    }

    public function test_teaching_guru_and_admin_can_download_with_safe_file_name(): void
    {
        foreach ([$this->guru, $this->admin()] as $user) {
            $response = $this->actingAs($user)->get(route('tugas.rekap.excel', $this->course));
            $response->assertOk()->assertDownload('rekap-nilai-mtk-10-'.str_replace('/', '-', $this->default->nama).'-20261210.xlsx');
        }
    }

    public function test_file_name_date_uses_jakarta_time(): void
    {
        $this->travelTo('2026-12-10 18:30:00'); // 01:30 WIB tanggal 11

        $this->actingAs($this->guru)->get(route('tugas.rekap.excel', $this->course))
            ->assertDownload('rekap-nilai-mtk-10-'.str_replace('/', '-', $this->default->nama).'-20261211.xlsx');
    }

    public function test_nilai_and_status_sheets_match_recap(): void
    {
        $a1 = $this->assignment($this->section, ['judul' => 'Tugas 1', 'urutan' => 1, 'nilai_maks' => 100]);
        $later = $this->section($this->course, ['urutan' => 2]);
        $a3 = $this->assignment($later, ['judul' => 'Tugas 3', 'urutan' => 1, 'nilai_maks' => 50, 'cara_kumpul' => CaraKumpul::Luring]);
        $a2 = $this->assignment($this->section, ['judul' => 'Tugas 2', 'urutan' => 2, 'nilai_maks' => 100,
            'tenggat' => now()->subHour(), 'boleh_terlambat' => true]);
        $this->assignment($this->section, ['judul' => 'Draf', 'urutan' => 3, 'terbit' => false]);

        // Ani: dinilai 85.5 (a1) dan 0 (a3); terlambat di a2.
        $this->submit($a1, $this->siswa[0]);
        $this->grade($a1, $this->siswa[0], 85.5);
        $this->grade($a3, $this->siswa[0], 0);
        $this->submit($a2, $this->siswa[0]);
        // Budi: dikumpulkan a1, lalu dikembalikan di a2? (a2 sudah lewat tenggat: terlambat lalu dikembalikan)
        $this->submit($a1, $this->siswa[1]);
        $this->submit($a2, $this->siswa[1]);
        $this->actingAs($this->guru)
            ->patch(route('tugas.kembalikan', ['assignment' => $a2, 'siswa' => $this->siswa[1]]), ['umpan_balik' => 'Perbaiki'])
            ->assertSessionHasNoErrors();
        // Citra: belum apa pun.

        $book = $this->workbook($this->actingAs($this->guru)->get(route('tugas.rekap.excel', $this->course)));
        $this->assertSame(['Nilai', 'Status'], $book->getSheetNames());

        $nilai = $book->getSheetByNameOrThrow('Nilai');
        $this->assertSame('Rekap Nilai Tugas', $nilai->getCell('A1')->getValue());
        $this->assertSame('Course', $nilai->getCell('A2')->getValue());
        $this->assertSame('Matematika X (MTK-10)', $nilai->getCell('C2')->getValue());
        $this->assertSame($this->default->nama, $nilai->getCell('C3')->getValue());
        $this->assertSame('Bu Guru', $nilai->getCell('C4')->getValue());
        $this->assertSame('10/12/2026 17:00 WIB', $nilai->getCell('C5')->getValue());
        $this->assertSame('D'.self::FIRST, $nilai->getFreezePane());

        // Kolom: hanya tugas terbit, urut section lalu urutan.
        $this->assertSame(
            ['No', 'Nama', 'Email', 'Tugas 1 (maks 100)', 'Tugas 2 (maks 100)', 'Tugas 3 (maks 50)', 'Rata-rata (%)', null],
            $this->rowValues($nilai, RecapSheet::TABLE_HEADER_ROW, 8),
        );
        $this->assertSame([1, 'Ani', 'ani@example.test', 85.5, null, 0, 42.8], $this->rowValues($nilai, self::FIRST, 7)); // (85,5% + 0%) / 2
        $this->assertSame([2, 'Budi', 'budi@example.test', null, null, null, null], $this->rowValues($nilai, self::FIRST + 1, 7));
        $this->assertSame([3, 'Citra', 'citra@example.test', null, null, null, null], $this->rowValues($nilai, self::FIRST + 2, 7));
        $this->assertNull($nilai->getCell([1, self::FIRST + 3])->getValue());

        // Angka disimpan sebagai angka, bukan teks.
        $this->assertSame(DataType::TYPE_NUMERIC, $nilai->getCell([4, self::FIRST])->getDataType());
        $this->assertSame(DataType::TYPE_NUMERIC, $nilai->getCell([6, self::FIRST])->getDataType());
        $this->assertSame(DataType::TYPE_NUMERIC, $nilai->getCell([7, self::FIRST])->getDataType());
        $this->assertSame(DataType::TYPE_NUMERIC, $nilai->getCell([1, self::FIRST])->getDataType());

        $status = $book->getSheetByNameOrThrow('Status');
        $this->assertSame('Status Pengumpulan Tugas', $status->getCell('A1')->getValue());
        $this->assertSame(['No', 'Nama', 'Email', 'Tugas 1', 'Tugas 2', 'Tugas 3', null], $this->rowValues($status, RecapSheet::TABLE_HEADER_ROW, 7));
        $this->assertSame([1, 'Ani', 'ani@example.test', 'Dinilai', 'Terlambat', 'Dinilai'], $this->rowValues($status, self::FIRST, 6));
        $this->assertSame([2, 'Budi', 'budi@example.test', 'Dikumpulkan', 'Dikembalikan', 'Belum mengumpulkan'], $this->rowValues($status, self::FIRST + 1, 6));
        $this->assertSame([3, 'Citra', 'citra@example.test', 'Belum mengumpulkan', 'Belum mengumpulkan', 'Belum mengumpulkan'], $this->rowValues($status, self::FIRST + 2, 6));
        $this->assertSame('D'.self::FIRST, $status->getFreezePane());
    }

    public function test_user_controlled_text_is_neutralised_against_formula_injection(): void
    {
        $this->course->forceFill(['nama' => '=HYPERLINK("http://x","klik")', 'kode' => null])->save();
        $this->siswa[0]->forceFill(['name' => '@SUM(1+1)'])->save();
        $this->siswa[1]->forceFill(['name' => "+cmd|' /C calc'!A0"])->save();
        $this->siswa[2]->forceFill(['name' => "\tTab", 'email' => '-2+3@example.test'])->save();
        $this->guru->forceFill(['name' => "\rGuru"])->save();
        $this->assignment($this->section, ['judul' => '=1+1']);

        $book = $this->workbook($this->actingAs($this->guru)->get(route('tugas.rekap.excel', $this->course)));

        foreach ($book->getAllSheets() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->getCellIterator() as $cell) {
                    $this->assertNotSame(DataType::TYPE_FORMULA, $cell->getDataType(), "{$sheet->getTitle()}!{$cell->getCoordinate()}");
                    $value = $cell->getValue();

                    if (is_string($value)) {
                        $this->assertDoesNotMatchRegularExpression('/^[=+\-@\t\r]/', $value, "{$sheet->getTitle()}!{$cell->getCoordinate()}");
                    }
                }
            }
        }

        $nilai = $book->getSheetByNameOrThrow('Nilai');
        $this->assertSame('\'=HYPERLINK("http://x","klik")', $nilai->getCell('C2')->getValue());
        // CR dinormalisasi XML menjadi LF saat dibaca ulang; yang penting diawali petik tunggal.
        $this->assertMatchesRegularExpression("/^'\\s?Guru$/", (string) $nilai->getCell('C4')->getValue());
        $this->assertSame("'=1+1 (maks 100)", $nilai->getCell([4, RecapSheet::TABLE_HEADER_ROW])->getValue());
        // Urut nama: "\tTab", "+cmd...", "@SUM..." (urutan database); semua dinetralkan.
        $names = array_map(fn (int $r) => $nilai->getCell([2, $r])->getValue(), range(self::FIRST, self::FIRST + 2));
        $this->assertEqualsCanonicalizing(["'@SUM(1+1)", "'+cmd|' /C calc'!A0", "'\tTab"], $names);
        $this->assertContains("'-2+3@example.test", array_map(fn (int $r) => $nilai->getCell([3, $r])->getValue(), range(self::FIRST, self::FIRST + 2)));
    }

    public function test_safe_text_only_prefixes_dangerous_leading_characters(): void
    {
        $this->assertSame('Ani', RecapSheet::safeText('Ani'));
        $this->assertSame('a=b', RecapSheet::safeText('a=b'));
        $this->assertSame("'=A1", RecapSheet::safeText('=A1'));
        $this->assertSame("'+1", RecapSheet::safeText('+1'));
        $this->assertSame("'-1", RecapSheet::safeText('-1'));
        $this->assertSame("'@x", RecapSheet::safeText('@x'));
        $this->assertSame("'\tx", RecapSheet::safeText("\tx"));
        $this->assertSame("'\rx", RecapSheet::safeText("\rx"));
    }

    public function test_empty_course_exports_header_only(): void
    {
        $empty = $this->course($this->guru, attributes: ['nama' => 'Kosong', 'kode' => null]);

        $response = $this->actingAs($this->guru)->get(route('tugas.rekap.excel', $empty));
        $response->assertDownload('rekap-nilai-kosong-'.str_replace('/', '-', $this->default->nama).'-20261210.xlsx');
        $book = $this->workbook($response);

        $nilai = $book->getSheetByNameOrThrow('Nilai');
        $this->assertSame('Kosong', $nilai->getCell('C2')->getValue());
        $this->assertSame(['No', 'Nama', 'Email', 'Rata-rata (%)'], $this->rowValues($nilai, RecapSheet::TABLE_HEADER_ROW, 4));
        $this->assertSame(RecapSheet::TABLE_HEADER_ROW, $nilai->getHighestDataRow());

        $status = $book->getSheetByNameOrThrow('Status');
        $this->assertSame(['No', 'Nama', 'Email'], $this->rowValues($status, RecapSheet::TABLE_HEADER_ROW, 3));
        $this->assertSame(RecapSheet::TABLE_HEADER_ROW, $status->getHighestDataRow());
    }

    public function test_file_name_contains_only_safe_characters(): void
    {
        $this->course->forceFill(['kode' => '../X "Kelas"/10;rm'])->save();

        $response = $this->actingAs($this->guru)->get(route('tugas.rekap.excel', $this->course));
        $response->assertOk();
        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertMatchesRegularExpression('/filename="?rekap-nilai-[a-z0-9-]+-20261210\.xlsx"?$/', $disposition);
        $this->assertStringContainsString('rekap-nilai-x-kelas-10rm-', $disposition);
    }
}
