<?php

/*
|--------------------------------------------------------------------------
| Pratinjau lampiran (docs/RENCANA-FITUR-2.md Tahap E)
|--------------------------------------------------------------------------
|
| Berkas Office (doc, docx, ppt, pptx, xls, xlsx, odt, odp, ods) dikonversi ke PDF oleh Gotenberg
| (LibreOffice) di antrean setelah diunggah, lalu ditampilkan dengan pdf.js. Gotenberg hanya bisa
| dihubungi dari jaringan internal (container `gotenberg` di dev-net, tanpa port ke host); tidak
| pernah dipanggil langsung di dalam request.
|
*/

$ekstensi = env('PRATINJAU_EKSTENSI');

return [

    // Matikan untuk berhenti mengantrekan konversi baru (pratinjau yang sudah ada tetap dilayani).
    'aktif' => (bool) env('PRATINJAU_AKTIF', true),

    // Alamat Gotenberg di jaringan internal.
    'gotenberg_url' => rtrim((string) env('GOTENBERG_URL', 'http://gotenberg:3000'), '/'),

    'ekstensi' => is_string($ekstensi) && trim($ekstensi) !== ''
        ? array_values(array_filter(array_map(fn (string $e) => strtolower(trim($e)), explode(',', $ekstensi))))
        : ['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'odt', 'odp', 'ods'],

    // Batas waktu satu permintaan konversi (detik). Harus di bawah `--api-timeout` Gotenberg dan batas
    // waktu job (`timeout` + 15 detik), dan batas waktu job di bawah retry_after antrean (90 detik).
    'timeout' => (int) env('PRATINJAU_TIMEOUT', 55),

    'connect_timeout' => (int) env('PRATINJAU_CONNECT_TIMEOUT', 5),

    // Jumlah percobaan job (termasuk yang pertama) dan jeda antarpercobaan (detik) untuk kegagalan
    // sementara (koneksi, batas waktu, HTTP 5xx/429).
    'percobaan' => (int) env('PRATINJAU_PERCOBAAN', 3),

    'jeda' => [30, 120],

    // Berkas asli yang lebih besar tidak dikonversi (kilobyte, bawaan 20 MB = batas unggah lampiran).
    'maks_input_kb' => (int) env('PRATINJAU_MAKS_INPUT_KB', 20 * 1024),

    // Hasil PDF yang lebih besar dibuang dan pratinjau ditandai gagal (kilobyte, bawaan 50 MB).
    'maks_output_kb' => (int) env('PRATINJAU_MAKS_OUTPUT_KB', 50 * 1024),

];
