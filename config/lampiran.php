<?php

/*
|--------------------------------------------------------------------------
| Lampiran (attachments)
|--------------------------------------------------------------------------
|
| Berkas materi, tugas, dan jawaban siswa (tabel `attachments`). Disimpan di disk privat
| (bukan public/) dengan nama acak; hanya bisa diunduh lewat route yang diotorisasi.
|
| Jenis berkas diperiksa dua kali: ekstensi nama berkas harus ada di `ekstensi`, dan jenis isi
| yang dideteksi server (finfo, bukan Content-Type dari browser) harus cocok dengan salah satu
| MIME untuk ekstensi itu di `mime`. Ekstensi tanpa entri di `mime` selalu ditolak.
|
| Batas ukuran PHP (upload_max_filesize, post_max_size) juga harus cukup; lihat docker/php/uploads.ini.
|
*/

$ekstensi = env('LAMPIRAN_EKSTENSI');

return [

    'disk' => env('LAMPIRAN_DISK', 'lampiran'),

    'ekstensi' => is_string($ekstensi) && trim($ekstensi) !== ''
        ? array_values(array_filter(array_map(fn (string $e) => strtolower(trim($e)), explode(',', $ekstensi))))
        : ['pdf', 'ppt', 'pptx', 'doc', 'docx', 'xls', 'xlsx', 'odt', 'odp', 'ods', 'txt', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'zip', 'mp4'],

    // Ukuran maksimum per berkas, dalam kilobyte (bawaan 20 MB).
    'maks_kb' => (int) env('LAMPIRAN_MAKS_KB', 20 * 1024),

    // Jumlah berkas maksimum dalam satu kali unggah.
    'maks_per_unggah' => (int) env('LAMPIRAN_MAKS_PER_UNGGAH', 10),

    // Ditampilkan di browser (Content-Disposition: inline); selain ini selalu diunduh.
    'inline' => ['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp'],

    // MIME hasil deteksi isi (finfo) yang diterima per ekstensi.
    'mime' => [
        'pdf' => ['application/pdf'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'odp' => ['application/vnd.oasis.opendocument.presentation', 'application/zip'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
        'txt' => ['text/plain'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'zip' => ['application/zip'],
        'mp4' => ['video/mp4'],
    ],

];
