<?php

namespace App\Http\Modules\Course\Contracts;

use App\Http\Modules\Course\Support\CourseCopy;

/**
 * Bagian modul hilir (materi, tugas, …) dalam "Salin course" (docs/RENCANA-FITUR-2.md Tahap D), didaftarkan
 * lewat CourseCopyService::register(). Course tidak mengenal modul hilir; ia menyalin course, guru, dan section
 * lalu memanggil setiap sumber di dalam transaksi yang sama.
 *
 * Aturan untuk implementasi:
 * - salin hanya item aktif (belum dihapus) di section asal ($copy->sourceSectionIds()), ke section baru
 *   ($copy->sectionId($lama)), dengan `urutan` yang sama;
 * - geser setiap tanggal dengan $copy->shift() dan kosongkan penanda proses (mis. `diumumkan_pada`);
 * - jangan salin data siswa (jawaban, nilai, catatan baca, pengingat, notifikasi);
 * - salin lampiran lewat $copy->copyAttachments() agar berkasnya tercatat dan dibersihkan bila gagal;
 * - jangan mengantrekan job/notifikasi (course baru berstatus draft); lempar exception untuk menggagalkan
 *   seluruh salinan.
 */
interface CourseCopySource
{
    public function copy(CourseCopy $copy): void;
}
