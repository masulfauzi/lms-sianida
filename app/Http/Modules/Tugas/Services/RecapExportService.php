<?php

namespace App\Http\Modules\Tugas\Services;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Http\Modules\Tugas\Exports\RecapExport;
use App\Http\Modules\Tugas\Exports\RecapSheet;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Ekspor Excel rekap nilai course (docs/RENCANA-FITUR-2.md, Tahap A). Data diambil dari
 * AssignmentTrackingService::recap() agar status dan rata-rata sama persis dengan halaman Rekap tugas;
 * hanya tugas terbit (urut section lalu urutan) yang menjadi kolom.
 */
class RecapExportService
{
    /** Zona waktu tanggal ekspor dan nama berkas. */
    public const string TIMEZONE = 'Asia/Jakarta';

    /** Label status di sheet "Status" (sama dengan trackingLabel di frontend). */
    public const array STATUS_LABELS = [
        'belum' => 'Belum mengumpulkan',
        'dikumpulkan' => 'Dikumpulkan',
        'terlambat' => 'Terlambat',
        'dikembalikan' => 'Dikembalikan',
        'dinilai' => 'Dinilai',
    ];

    public function __construct(
        protected AssignmentTrackingService $tracking,
        protected CourseService $courses,
        protected TahunAjaranService $tahunAjaran,
    ) {}

    public function build(Course $course, CarbonInterface $at): RecapExport
    {
        $recap = $this->tracking->recap($course);
        $assignments = array_values(array_filter($recap['assignments'], fn (array $a) => $a['terbit']));

        $kode = $course->kode !== null && $course->kode !== '' ? " ({$course->kode})" : '';
        $meta = [
            ['Course', $course->nama.$kode],
            ['Tahun ajaran', $this->tahunAjaranNama($course) ?? '-'],
            ['Guru', $this->courses->guruOf($course)->map(fn (User $u) => $u->name)->implode(', ') ?: '-'],
            ['Diekspor', $at->copy()->setTimezone(self::TIMEZONE)->format('d/m/Y H:i').' WIB'],
        ];

        $identity = ['No', 'Nama', 'Email'];
        $nilaiRows = [];
        $statusRows = [];

        foreach ($recap['rows'] as $i => $row) {
            $nilai = [$i + 1, $row['name'], $row['email']];
            $status = [$i + 1, $row['name'], $row['email']];

            foreach ($assignments as $a) {
                $cell = $row['cells'][$a['id']] ?? ['status' => 'belum', 'nilai' => null];
                $nilai[] = $cell['status'] === 'dinilai' && $cell['nilai'] !== null ? $this->number($cell['nilai']) : null;
                $status[] = self::STATUS_LABELS[$cell['status']];
            }

            $nilai[] = $row['rata_rata'];
            $nilaiRows[] = $nilai;
            $statusRows[] = $status;
        }

        return new RecapExport("Rekap nilai {$course->nama}", [
            new RecapSheet(
                'Nilai',
                'Rekap Nilai Tugas',
                $meta,
                [...$identity, ...array_map(fn (array $a) => "{$a['judul']} (maks {$a['nilai_maks']})", $assignments), 'Rata-rata (%)'],
                $nilaiRows,
            ),
            new RecapSheet(
                'Status',
                'Status Pengumpulan Tugas',
                $meta,
                [...$identity, ...array_map(fn (array $a) => $a['judul'], $assignments)],
                $statusRows,
            ),
        ]);
    }

    /**
     * rekap-nilai-{kode}-{tahun-ajaran}-{YYYYmmdd}.xlsx, hanya huruf kecil, angka, dan tanda hubung
     * (kode kosong: nama course).
     */
    public function fileName(Course $course, CarbonInterface $at): string
    {
        $slug = fn (?string $value) => trim(Str::limit(Str::slug(str_replace(['/', '\\'], '-', (string) $value)), 60, ''), '-');

        $parts = array_filter([
            'rekap-nilai',
            $slug($course->kode) ?: $slug($course->nama),
            $slug($this->tahunAjaranNama($course)),
            $at->copy()->setTimezone(self::TIMEZONE)->format('Ymd'),
        ], fn (string $part) => $part !== '');

        return implode('-', $parts).'.xlsx';
    }

    protected function tahunAjaranNama(Course $course): ?string
    {
        return $this->tahunAjaran->find($course->tahun_ajaran_id)?->nama;
    }

    protected function number(string $value): int|float
    {
        $number = (float) $value;

        return floor($number) === $number ? (int) $number : $number;
    }
}
