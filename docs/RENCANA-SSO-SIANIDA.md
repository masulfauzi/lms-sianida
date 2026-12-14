# Rencana Fitur: Login Siswa lewat SSO Sianida

Status: **diimplementasikan** (branch `feat/lms-sso` di LMS dan Sianida). Melengkapi
`docs/RENCANA-LMS.md` dan `docs/RENCANA-FITUR-2.md`; aturan umum tabel (UUID,
soft delete, unik-aktif) tetap berlaku.

## Tujuan

Siswa masuk ke LMS memakai **username dan password Sianida**. LMS tidak
menyimpan password siswa; Sianida adalah sumber kebenaran kredensial.

Alur yang diminta:

1. Siswa login di LMS dengan username + password. Jika username **sudah ada**
   di LMS, password dicek ke Sianida. Cocok → login sebagai siswa.
2. Jika username **belum ada** di LMS, username + password dicek ke Sianida.
   Cocok → data siswa dibuat di LMS (role `siswa`), lalu login.

Catatan: kedua langkah sama-sama memanggil Sianida. Bedanya hanya apa yang
terjadi setelah verifikasi berhasil: **perbarui** user yang ada atau **buat**
user baru. Implementasinya jadi satu jalur "verifikasi lalu upsert".

Admin dan guru **tetap** login dengan email + password lokal LMS (tidak
berubah).

## Kondisi saat ini (hasil telaah kode)

**LMS (`lms-sianida`)** — Laravel 13 + Fortify + Inertia/Vue.

- Login Fortify bawaan, field `email` (`config/fortify.php` → `username = email`).
  Belum ada `Fortify::authenticateUsing`.
- Tabel `users`: UUID, `name`, `email` (unik-aktif), `password`,
  `deactivated_at`, soft delete. **Tidak ada kolom `username`** dan tidak ada
  penghubung ke Sianida.
- `User` mengimplementasikan `MustVerifyEmail`; route modul memakai middleware
  `verified`.
- Peran lewat spatie/permission, enum `App\Enums\Role` (`admin`, `guru`, `siswa`).
- Rate limiter `login`: 5/menit per (username|IP).
- Akun soft delete / nonaktif sudah ditolak untuk login dan passkey.

**Sianida** — Laravel 9.

- `users`: `id` (string 36), `username`, `email` (unik), `password` (bcrypt,
  `Hash::check`), `identitas` (= `siswa.nik` untuk akun siswa).
- Akun siswa = `users.identitas` berpasangan dengan `siswa.nik`
  (`siswa.deleted_at` null; `siswa.is_lulus` ≠ 1 untuk siswa aktif).
- `POST /api/login` sudah ada, tetapi **tidak cocok** dipakai LMS: menerbitkan
  token Sanctum setiap dipanggil, tidak membatasi ke siswa, dan memakai limiter
  API umum (60/menit per IP — seluruh login LMS keluar dari satu IP server).
- Sudah ada **preseden server-to-server**: SSO Ujian Online
  (`UjianSsoController`, middleware `EnsureUjianSsoSecret`, limiter
  `ujian-sso-verify`, secret di `config/services.php`). Pola ini dipakai ulang.

## Rancangan

### A. Sianida: endpoint verifikasi untuk LMS (server-to-server)

`POST /api/lms/verify-siswa`

- Header `X-LMS-Secret` (secret baru `LMS_SSO_SECRET`, dibandingkan
  `hash_equals`). Middleware `EnsureLmsSsoSecret` meniru `EnsureUjianSsoSecret`:
  secret salah dibatasi per IP dengan counter sendiri.
- Body: `{ "username": "...", "password": "..." }`.
- Logika:
    1. Cari `users` by `username` (non-deleted) + join `siswa` by `nik`
       (non-deleted).
    2. `Hash::check(password, users.password)`.
    3. Tolak jika bukan siswa, siswa sudah lulus, atau password salah.
- Respons sukses `200`:

    ```json
    {
        "user_id": "uuid-users-sianida",
        "siswa_id": "uuid-siswa",
        "username": "...",
        "name": "...",
        "email": "... | null",
        "nis": "...",
        "nisn": "...",
        "kelas": { "id": "...", "nama": "...", "tingkat": "XI" }
    }
    ```

    `kelas` dari `pesertadidik` semester aktif (boleh `null`); belum dipakai LMS
    sekarang, disiapkan untuk sinkron kelas nanti.

- Respons gagal: **satu bentuk untuk semua penyebab** kredensial
  (`401 {"message":"Kredensial tidak valid"}`) agar tidak membocorkan apakah
  username ada. Status siswa lulus/bukan siswa boleh dibedakan dengan kode
  `403` + `reason` **hanya setelah** password terbukti benar.
- Rate limit: limiter `lms-sso-verify` khusus (mis. 2000/menit, kunci
  `lms`), keluar dari `throttle:api` — sama seperti ujian. Pembatasan per
  siswa tetap dilakukan LMS.
- Password dan secret **tidak pernah** ditulis ke log.
- Tes feature: sukses, password salah, username tidak ada, bukan siswa,
  siswa lulus, siswa terhapus, secret salah/kosong, rate limit.

### B. LMS: skema

Migration baru (bukan mengubah migration lama):

- `users.username` — string nullable, **unik-aktif** (`uniqueActive`).
  Dipakai untuk login siswa.
- `users.sianida_user_id` — string(36) nullable, unik-aktif, di-index.
  Kunci penghubung yang stabil (username di Sianida bisa diganti).
- `users.sianida_synced_at` — timestamp nullable (terakhir verifikasi sukses).
- Opsional: `users.nis`, `users.nisn` — tampil di daftar anggota/rekap.

Pencocokan user LMS: **utamakan `sianida_user_id`**, fallback `username`.
Langkah 1 di alur ("ada data username") tetap terpenuhi; ID dipakai supaya
penggantian username di Sianida tidak menciptakan akun ganda.

### C. LMS: klien Sianida

`app/Services/Sianida/SianidaClient.php`

- `verifySiswa(string $username, string $password): SianidaSiswa|null`
  memakai `Http::baseUrl(config('services.sianida.url'))->withHeaders([...])
  ->timeout(5)->connectTimeout(3)->retry(1, 200)`. Retry hanya untuk galat
  koneksi, **bukan** 401.
- Mengembalikan DTO `SianidaSiswa` (readonly) atau `null` saat kredensial
  ditolak. Galat jaringan / 5xx → lempar `SianidaUnavailableException`.
- Config `config/services.php`:

    ```php
    'sianida' => [
        'url' => env('SIANIDA_URL'),
        'secret' => env('SIANIDA_LMS_SECRET'),
        'timeout' => (int) env('SIANIDA_TIMEOUT', 5),
    ],
    ```

    Tambahkan ke `.env.example` tanpa nilai rahasia.

### D. LMS: alur autentikasi

`app/Actions/Fortify/AuthenticateUser.php`, didaftarkan lewat
`Fortify::authenticateUsing(...)` di `FortifyServiceProvider`.

Form login mengirim field `login` (bisa email atau username) + `password`.

```
input mengandung "@"?
├─ ya  → login lokal (admin/guru): cari by email, Hash::check, tolak nonaktif.
└─ tidak → login siswa via Sianida:
     1. $remote = SianidaClient::verifySiswa(username, password)
        ├─ null → gagal (pesan umum "Username atau kata sandi salah").
        └─ Sianida tidak bisa dihubungi → gagal dengan pesan
           "Layanan Sianida sedang tidak dapat dihubungi, coba lagi."
     2. Cari user LMS: by sianida_user_id, lalu by username (withTrashed).
        ├─ ditemukan & soft-deleted → TOLAK (akun dihapus admin; jangan
        │   dibuat ulang diam-diam).
        ├─ ditemukan & deactivated → TOLAK.
        ├─ ditemukan, tetapi bukan role siswa → TOLAK (cegah username
        │   guru/admin diambil alih lewat Sianida).
        ├─ ditemukan → perbarui name/username/nis/nisn/sianida_synced_at.
        └─ tidak ditemukan → BUAT user (langkah 2 alur):
              name, username, sianida_user_id, nis/nisn,
              email (lihat aturan email), password acak tak terpakai,
              email_verified_at = now(), role siswa.
     3. return $user → Fortify melanjutkan (2FA bila aktif, session, redirect).
```

Pembuatan user dibungkus `DB::transaction` + kunci (`Cache::lock` per
`sianida_user_id`) agar dua login paralel tidak membuat akun ganda; unik-aktif
di DB menjadi pengaman terakhir.

**Aturan email siswa baru**

- Pakai email dari Sianida jika valid dan belum dipakai akun aktif lain di LMS.
- Jika kosong/bentrok: email placeholder
  `{username}@siswa.sianida.invalid` (domain `.invalid` tidak bisa dikirimi).
  Notifikasi LMS saat ini hanya di aplikasi, jadi aman.
- `email_verified_at` diisi saat dibuat, karena identitas sudah diverifikasi
  Sianida dan route modul memakai `verified`.

**Password lokal siswa**

- Kolom `password` diisi `Hash::make(Str::random(64))` — tidak pernah dipakai.
- Siswa SSO **tidak bisa** login lokal by email, reset password, atau ganti
  password di LMS: sembunyikan menu & tolak di controller/Fortify action untuk
  user dengan `sianida_user_id` terisi. Tampilkan info "Ganti kata sandi di
  Sianida".
- Fitur yang butuh "konfirmasi kata sandi" (`password.confirm`, 2FA setup)
  untuk siswa SSO: arahkan konfirmasi ke Sianida juga lewat
  `Fortify::confirmPasswordsUsing`, atau matikan 2FA untuk siswa SSO
  (**perlu keputusan**, lihat bawah).

**Rate limit LMS**

- Limiter `login` diubah memakai field `login` (bukan `email`): tetap 5/menit
  per (login|IP). Tambah limiter per username saja (mis. 10/menit) agar satu
  akun siswa tidak bisa ditebak dari banyak IP.
- Panggilan ke Sianida hanya terjadi setelah lolos limiter.

**Sianida tidak tersedia**

- Default: **gagal tertutup** (siswa tidak bisa login), pesan jelas, dicatat
  ke log tanpa kredensial.
- Sesi siswa yang sudah login tidak terdampak.

### E. LMS: UI

- `resources/js/pages/auth/Login.vue`: field `email` → `login`,
  label "Email atau Username Sianida", `type="text"`,
  `autocomplete="username"`. Petunjuk kecil: "Siswa: gunakan akun Sianida."
- Halaman pengaturan profil/kata sandi: untuk siswa SSO, field email/password
  disembunyikan; tampil badge "Akun Sianida".
- Modul Pengguna (admin): tampilkan kolom username/NIS dan tanda "Sianida";
  admin tidak bisa mengubah password siswa SSO, tetapi tetap bisa
  menonaktifkan/menghapus.

### F. Pengujian (LMS)

Feature test dengan `Http::fake()` untuk Sianida:

- Langkah 1: username ada di LMS + Sianida OK → login, data diperbarui.
- Langkah 1: username ada + Sianida menolak → gagal, tidak ada perubahan.
- Langkah 2: username belum ada + Sianida OK → user dibuat, role siswa,
  email terverifikasi, login.
- Langkah 2: username belum ada + Sianida menolak → gagal, tidak ada user.
- Username Sianida berubah → user lama ditemukan via `sianida_user_id`.
- User soft-deleted / nonaktif → ditolak walau Sianida OK.
- Username bentrok dengan guru/admin lokal → ditolak.
- Email Sianida bentrok → placeholder dipakai.
- Sianida timeout/5xx → pesan "tidak dapat dihubungi", tidak ada user dibuat.
- Login admin/guru by email tetap jalan (regresi).
- Siswa SSO tidak bisa reset/ganti password lokal.
- Rate limiter aktif sebelum memanggil Sianida (`Http::assertNothingSent`).
- Password tidak muncul di log.

## Urutan kerja

1. **Sianida**: endpoint `POST /api/lms/verify-siswa` + middleware secret +
   limiter + tes. Deploy, isi `LMS_SSO_SECRET`.
2. **LMS skema**: migration `username`, `sianida_user_id`,
   `sianida_synced_at` (+ nis/nisn), update model `User` (`@property`,
   fillable, hidden).
3. **LMS klien**: `SianidaClient`, DTO, exception, config + `.env.example`.
4. **LMS autentikasi**: `AuthenticateUser` + `authenticateUsing`, limiter,
   ubah field login.
5. **LMS pembatasan siswa SSO**: reset/ganti password, konfirmasi password,
   2FA.
6. **LMS UI**: Login.vue, pengaturan, modul Pengguna; regenerate Wayfinder.
7. **Tes + kualitas**: PHPUnit (Sianida & LMS), Pint, PHPStan, `vue-tsc`.
8. Uji manual end-to-end di lingkungan dev (docker compose), lalu rilis.

Perkiraan: Sianida ±0,5 hari; LMS ±1,5–2 hari termasuk tes.

## Keputusan pemilik proyek

1. Endpoint baru khusus server-to-server (`/api/lms/verify-siswa`, kemudian disatukan menjadi `/api/lms/verify` untuk siswa dan guru — lihat `RENCANA-SSO-SIANIDA-GURU.md`), bukan `/api/login`.
2. Siswa lulus **tidak** boleh login LMS.
3. Akun siswa LMS yang dihapus admin **ditolak** (tidak dibuat ulang otomatis).
4. Sianida tidak bisa dihubungi → login siswa **gagal** (tanpa cache password).
5. **2FA dimatikan** untuk siswa SSO; pendaftaran passkey, konfirmasi/ganti/reset
   kata sandi, ubah & hapus profil juga ditutup (`RestrictSianidaAccount`).
6. **Siswa lama yang dibuat manual di LMS dihapus** (soft delete) dengan
   `php artisan sso:hapus-siswa-lokal --force` (tanpa `--force` = pratinjau).
   Akun yang juga guru/admin tidak disentuh.
7. Sinkron kelas → course otomatis: fitur terpisah.

## Catatan implementasi

- Field form login sekarang `login` (`config/fortify.php` → `username = login`);
  berisi email (admin/guru) atau username siswa.
- Fortify memanggil callback autentikasi dua kali bila 2FA aktif; hasilnya
  disimpan per request sehingga Sianida hanya dihubungi sekali.
- Rate limit login: 5/menit per (login|IP) dan 10/menit per akun.
- Siswa yang masih dibuat lokal (mis. lewat modul Pengguna atau seeder demo)
  tetap bisa login dengan email; hanya akun SSO yang ditolak login lokal.
- Env LMS: `SIANIDA_URL`, `SIANIDA_LMS_SECRET`, `SIANIDA_TIMEOUT`.
  Env Sianida: `LMS_SSO_SECRET` (nilai sama dengan `SIANIDA_LMS_SECRET`),
  `LMS_SSO_VERIFY_PER_MINUTE`.

## Di luar lingkup

- SSO berbasis redirect/OAuth (siswa diarahkan ke halaman login Sianida).
- Login guru via Sianida (`/api/login-guru`).
- Sinkron massal data siswa terjadwal (bisa memakai pola `/api/ujian/siswa`).
