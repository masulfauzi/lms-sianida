# Rencana Fitur: Login Guru lewat SSO Sianida

Status: **draf rencana**, belum diimplementasikan. Lanjutan dari
`docs/RENCANA-SSO-SIANIDA.md` (SSO siswa, branch `feat/lms-sso`).

## Tujuan

Guru masuk LMS memakai **username dan password Sianida**, dengan alur yang sama
seperti siswa:

1. Username sudah ada di LMS → password dicek ke Sianida. Cocok → login
   sebagai guru.
2. Username belum ada di LMS → username + password dicek ke Sianida. Cocok →
   akun guru dibuat di LMS (role `guru`), lalu login.

Admin tetap login dengan email + password lokal LMS.

## Perbedaan penting dengan siswa

| Hal                | Siswa                             | Guru                                                                |
| ------------------ | --------------------------------- | ------------------------------------------------------------------- |
| Akun lama di LMS   | Dihapus (`sso:hapus-siswa-lokal`) | **Tidak boleh dihapus**: guru memiliki course, materi, tugas, nilai |
| Penanda di Sianida | `users.identitas` = `siswa.nik`   | `users.identitas` = `guru.nik` (sama seperti `/api/login-guru`)     |
| Status nonaktif    | `siswa.is_lulus = 1`              | `guru.is_aktif = 0` (keluar/pensiun)                                |
| Identitas tambahan | NIS, NISN                         | NIP                                                                 |
| Tumpang tindih     | —                                 | Guru bisa juga **admin** di LMS                                     |

Karena itu bagian tersulit adalah **menautkan akun guru LMS yang sudah ada** ke
akun Sianida-nya, bukan membuat akun baru.

## Kondisi Sianida (hasil telaah kode)

- `users` (id, username, email, password, identitas) + `guru` (id, nik, nama,
  nip, email, is_aktif, soft delete).
- `POST /api/login-guru` sudah ada (join `guru.nik = users.identitas`), tetapi
  menerbitkan token Sanctum dan memakai limiter API umum, sehingga tidak cocok
  dipakai server LMS (alasan sama seperti siswa).
- Endpoint `POST /api/lms/verify-siswa` dari tahap siswa **belum di-deploy**,
  jadi bentuknya masih bisa diubah tanpa masalah kompatibilitas.

## Rancangan

### A. Sianida: satu endpoint verifikasi untuk siswa dan guru

Saat login, LMS tidak tahu username itu milik siswa atau guru. Jadi endpoint
diganti menjadi satu: **`POST /api/lms/verify`** yang menentukan perannya sendiri.
`/api/lms/verify-siswa` dihapus (belum dipakai di mana pun).

- Header, middleware secret, limiter `lms-sso-verify`, larangan log: **tetap**.
- Logika:
    1. Cari `users` by `username` (non-deleted), `Hash::check` (dengan hash
       pengganti bila username tidak ada).
    2. Password salah → `401` seragam.
    3. Cocokkan `users.identitas` ke `siswa.nik` dan `guru.nik`
       (keduanya non-deleted).
    4. Siswa → aturan lama (lulus → `403 reason=lulus`).
    5. Guru → `guru.is_aktif = 0` → `403 reason=guru_nonaktif`.
    6. Bukan keduanya → `403 reason=bukan_siswa_atau_guru`.
    7. Bila NIK tercatat sebagai siswa **dan** guru (data kotor): guru
       didahulukan dan dicatat ke log (tanpa password).
- Respons sukses:

    ```json
    {
        "peran": "guru",
        "user_id": "uuid-users-sianida",
        "guru_id": "uuid-guru",
        "username": "...",
        "name": "guru.nama",
        "email": "guru.email ?: users.email",
        "nip": "... | null"
    }
    ```

    Untuk siswa: `"peran": "siswa"` + field yang sudah ada (siswa_id, nis,
    nisn, kelas).

- Tes: semua tes siswa dipindah ke endpoint baru + tes guru (sukses, guru
  nonaktif, guru terhapus, NIK ganda siswa/guru, password salah guru).

### B. LMS: skema

Migration baru:

- `users.nip` — string(30) nullable.
- Kolom `username`, `sianida_user_id`, `sianida_synced_at` dari tahap siswa
  dipakai juga untuk guru (tidak perlu kolom baru per peran).

### C. LMS: klien dan provisioning

- `SianidaSiswa` → diganti `SianidaAkun` (DTO) dengan `peran`
  (`siswa`|`guru`), plus `guruId`, `nip`. `SianidaClient::verifySiswa()` →
  `verify()` memanggil `/api/lms/verify`.
- `SianidaSiswaProvisioner` → `SianidaAccountProvisioner`. Urutan pencarian
  akun LMS:
    1. by `sianida_user_id` (sama seperti siswa).
    2. **Khusus guru, akun belum tertaut**: by email Sianida → akun LMS aktif
       ber-role `guru`, `sianida_user_id` masih null (lihat bagian D).
    3. Tidak ketemu → buat akun baru ber-role sesuai `peran`.
- Peran tidak pernah dicabut otomatis: guru yang juga admin tetap admin.
  Bila akun LMS tertaut ber-role siswa tetapi Sianida kini bilang guru (atau
  sebaliknya), login **ditolak** dengan pesan "hubungi admin" dan dicatat ke
  log; admin yang memutuskan.
- Akun dihapus/nonaktif di LMS → ditolak (sama seperti siswa).
- Pesan error baru: guru nonaktif di Sianida → "Akun guru Anda tidak aktif di
  Sianida. Hubungi admin sekolah."

### D. Menautkan akun guru LMS yang sudah ada

Dua cara, saling melengkapi:

1. **Command terkontrol (utama):** `php artisan sso:tautkan-guru`
    - Mengambil daftar guru dari Sianida lewat endpoint sinkron baru
      `GET /api/lms/guru` (secret yang sama; isi: user_id, username, nama,
      email, nip, is_aktif — tanpa password).
    - Mencocokkan dengan guru LMS yang belum tertaut berdasarkan **email**
      (tanpa membedakan huruf besar/kecil).
    - Tanpa `--force`: tabel pratinjau "cocok / tidak cocok / ganda". Dengan
      `--force`: isi `sianida_user_id`, `username`, `nip`.
    - Guru LMS yang tidak cocok dilaporkan agar admin bisa memperbaiki email
      di salah satu sisi lalu menjalankan ulang.
2. **Penautan otomatis saat login (cadangan):** bila belum tertaut lewat
   command, login guru pertama kali menautkan akun berdasarkan email yang
   sama persis, **hanya** jika akun LMS itu ber-role guru, bukan admin, dan
   belum tertaut. Selain itu dibuat akun baru.

Akun yang sudah tertaut **tidak bisa lagi** login dengan email + password
lokal (sama seperti siswa SSO). Password lokal lama dibiarkan di database,
tetapi tidak dipakai.

### E. Admin LMS

Rekomendasi: **akun ber-role admin tidak ditautkan ke Sianida** dan tetap login
lokal dengan email. Alasan: admin butuh 2FA/passkey dan jalur masuk yang tidak
bergantung pada Sianida (mis. saat Sianida mati). Guru yang juga admin:

- login dengan **email** → masuk sebagai admin+guru (seperti sekarang);
- login dengan **username Sianida** → ditolak dengan pesan "Akun admin masuk
  dengan email".

### F. Pembatasan akun guru SSO

`RestrictSianidaAccount` sudah berlaku untuk semua akun ber-`sianida_user_id`,
jadi otomatis berlaku untuk guru: tanpa 2FA, passkey, ganti/reset/konfirmasi
kata sandi, ubah/hapus profil.

Hal yang perlu dicek: fitur guru yang memakai `password.confirm` (mis.
tindakan sensitif di modul Course/Tugas). Bila ada, ganti dengan konfirmasi
biasa (dialog) untuk akun SSO, atau konfirmasi ulang ke Sianida.

### G. UI

- Login: label "Email (admin) atau username Sianida (guru & siswa)".
- Profil guru SSO: tampil nama, username, NIP (read-only), sama seperti siswa.
- Modul Pengguna (admin): kolom/tanda "Sianida" + username; admin tidak bisa
  mengganti password akun SSO; tombol membuat guru manual diberi peringatan
  (guru seharusnya masuk lewat Sianida).

### H. Pengujian (LMS)

- Alur 1 guru: akun tertaut + Sianida OK → login, data diperbarui.
- Alur 2 guru: belum ada → dibuat role guru.
- Penautan otomatis: guru LMS lama dengan email sama → tertaut, course
  miliknya tetap miliknya, tidak ada akun ganda.
- Tidak menautkan ke akun admin / akun siswa / akun yang sudah tertaut.
- Guru nonaktif di Sianida → ditolak, akun LMS tidak berubah.
- Peran tidak cocok (siswa ↔ guru) → ditolak.
- Admin login via username Sianida → ditolak; via email → tetap bisa.
- Guru tertaut tidak bisa login email + password lokal.
- `sso:tautkan-guru`: pratinjau tidak mengubah apa pun; `--force` menautkan;
  email ganda dilaporkan dan dilewati.
- Seluruh tes siswa tetap hijau setelah refactor ke `/api/lms/verify`.

## Urutan kerja

1. **Sianida**: `/api/lms/verify` (siswa + guru), hapus `verify-siswa`,
   `GET /api/lms/guru`, tes.
2. **LMS refactor**: DTO `SianidaAkun`, `verify()`, provisioner umum; semua tes
   siswa tetap lulus.
3. **LMS guru**: migration `nip`, provisioning guru, aturan admin, penautan
   otomatis, tes.
4. **Command** `sso:tautkan-guru` + tes.
5. **UI**: label login, profil guru, tanda di modul Pengguna.
6. Pint, PHPStan, `vp check`, `vue-tsc`, uji migration di MySQL.
7. **Rilis**: deploy Sianida → set secret → deploy LMS → `migrate` →
   `sso:tautkan-guru` (pratinjau, perbaiki email, lalu `--force`) →
   `sso:hapus-siswa-lokal --force`.

Perkiraan: Sianida ±0,5 hari; LMS ±1–1,5 hari. Dikerjakan di branch
`feat/lms-sso` yang sama.

## Keputusan yang perlu dari pemilik proyek

1. **Satu endpoint `/api/lms/verify`** untuk siswa dan guru (rekomendasi), atau
   endpoint terpisah `verify-guru`?
2. **Cara menautkan guru lama**: command `sso:tautkan-guru` berbasis email +
   penautan otomatis saat login (rekomendasi), atau command saja?
3. **Admin**: tetap login lokal dan tidak ditautkan (rekomendasi), atau admin
   yang juga guru boleh masuk via Sianida (kehilangan 2FA dan tidak bisa
   masuk saat Sianida mati)?
4. **Guru lama yang tidak ketemu pasangannya di Sianida**: dibiarkan tetap
   login lokal sampai diperbaiki (rekomendasi), atau dinonaktifkan?
5. **Guru boleh tetap login dengan email setelah tertaut?** Rekomendasi:
   tidak (satu pintu masuk, password dikelola Sianida).
6. **Guru nonaktif di Sianida** (`is_aktif = 0`): hanya ditolak saat login
   (rekomendasi), atau akun LMS-nya juga otomatis dinonaktifkan oleh sinkron
   berkala?
