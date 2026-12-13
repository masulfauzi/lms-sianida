# LMS Skanida

Learning Management System (LMS) SMKN 2 Semarang, dibangun di atas starter kit
Vue resmi Laravel (login, verifikasi email, 2FA, passkey, pengaturan akun) dengan
arsitektur modul dan peran admin/guru/siswa.

## Fitur

| Modul                 | Isi                                                                                                                                                                                                                                                 |
| --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Pengguna**          | Admin mengelola akun guru, siswa, dan admin (nonaktif, hapus/pulihkan).                                                                                                                                                                             |
| **Periode**           | Tahun ajaran dan default; guru/admin bisa berpindah periode per sesi (termasuk periode lama).                                                                                                                                                       |
| **Course**            | Course per tahun ajaran (draf/terbit/arsip), beberapa guru, anggota siswa, kode gabung (dengan rate limit), section dengan jadwal tampil.                                                                                                           |
| **Materi**            | Materi teks berformat, berkas, tautan, video YouTube/Vimeo; draf/terbit, urutan, hapus/pulihkan; catatan buka/selesai, tracking per materi, dan progress siswa.                                                                                     |
| **Tugas**             | Tugas berkas/teks/keduanya/luring dengan waktu buka, tenggat, dan batas terlambat; draf dan pengumpulan siswa, penilaian (desimal) dan umpan balik, pengembalian untuk revisi, tracking per tugas, rekap siswa × tugas, dan pengingat di dashboard. |
| **Notifikasi** (core) | Notifikasi di aplikasi (lonceng di header): tugas/materi baru, nilai keluar, tugas dikembalikan, ringkasan jawaban masuk untuk guru, pengingat tenggat 24 jam dan 3 jam; bisa dimatikan per jenis.                                                  |

Lampiran (materi, tugas, jawaban) disimpan di disk privat dan hanya bisa diunduh
lewat route yang diotorisasi. Semua tabel domain memakai UUID dan soft delete
berantai. Rencana dan keputusan desain: [docs/RENCANA-LMS.md](docs/RENCANA-LMS.md).
Belum tersedia (ditunda): salin course, impor siswa, pengumuman, kuis, forum,
presensi, notifikasi email/WhatsApp.

Tidak ada pendaftaran mandiri: `/register` dimatikan dan akun hanya dibuat oleh
admin lewat modul Pengguna. Akun admin pertama dibuat oleh seeder (lihat di
bawah).

## Arsitektur modul

Setiap fitur berada di `app/Http/Modules/{Modul}` (route, controller, model,
policy, halaman Vue, migration, test) dan ditemukan otomatis. Modul baru:
`php artisan make:module NamaModul`. Detail aturan, peran, dan permission ada di
[docs/ARSITEKTUR-MODUL.md](docs/ARSITEKTUR-MODUL.md).

## Teknologi

| Komponen                  | Versi                   |
| ------------------------- | ----------------------- |
| PHP                       | 8.5.13                  |
| Laravel                   | 13.46.0                 |
| Inertia (Laravel / Vue)   | 3.8.0 / 3.11.0          |
| Vue                       | 3.5.47                  |
| Vite                      | 8.3.8 (via Vite+ 1.8.0) |
| Tailwind CSS              | 4.3.5                   |
| Node.js                   | 24.24.0                 |
| MySQL                     | 8.4                     |
| spatie/laravel-permission | 8.6.1                   |

Build memakai Vite+ (`vp`), bawaan starter kit.

## Menjalankan (development)

Prasyarat: Docker + Docker Compose, network Docker `dev-net`, dan container
MySQL `mysql8` di network itu dengan database `lms-skanida` (utf8mb4). PHP dan
Composer tidak perlu dipasang di host.

Pemasangan pertama:

```bash
cp .env.example .env          # lalu isi DB_PASSWORD
docker compose build
docker compose run --rm app composer install
docker compose run --rm app npm ci
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan migrate
# isi SEED_ADMIN_PASSWORD di .env, lalu:
docker compose run --rm app php artisan db:seed
docker compose run --rm app npm run build
docker compose up -d
```

`db:seed` membuat peran/permission dan akun admin awal **admin@mail.com**
(nama Administrator) dengan kata sandi dari `SEED_ADMIN_PASSWORD`. Tanpa nilai
itu seeder gagal (tidak ada kata sandi bawaan). Bila akun sudah ada, kata
sandinya tidak diubah. Repositori ini publik: kata sandi hanya boleh ada di
`.env` (tidak di-commit). Setelah login, segera ganti kata sandi lewat
pengaturan akun dan kosongkan kembali `SEED_ADMIN_PASSWORD`.

**Akun dan data demo** (hanya bila `APP_ENV=local`): `db:seed` juga membuat
`guru.demo@mail.com`, `siswa1.demo@mail.com`, `siswa2.demo@mail.com` dengan kata
sandi yang sama dari `SEED_ADMIN_PASSWORD` (tidak ada kata sandi bawaan; akun yang
sudah ada tidak diubah), course "Course Demo" (kode gabung `DEMO-01`) berisi dua
section, materi contoh, satu tugas berkas dengan jawaban teks dari siswa1, dan satu
tugas luring. Seeder demo idempoten dan tidak berjalan di produksi. Akun demo
memakai kata sandi admin awal, jadi jangan aktifkan `APP_ENV=local` di server
yang bisa diakses publik.

**Memperbarui database yang sudah ada** (setelah menarik perubahan):

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan permission:sync-modules
docker compose exec app npm run build
# opsional, data demo (APP_ENV=local, SEED_ADMIN_PASSWORD terisi sementara):
docker compose exec app php artisan db:seed
```

Buka <http://localhost:8000>. Setelah itu cukup:

```bash
docker compose up -d                        # menyalakan app, queue, scheduler, dan gotenberg
docker compose logs -f app                  # melihat log
docker compose exec app npm run build       # setelah mengubah frontend
docker compose restart queue                # setelah mengubah kode PHP (worker menyimpan kode di memori)
docker compose down                         # mematikan
```

**Antrean, scheduler, dan pratinjau.** `docker compose up -d` juga menyalakan container berikut (tanpa
port ke host, di `dev-net`; `queue` dan `scheduler` memakai image, volume, dan `.env` yang sama dengan `app`):

- `queue` — `php artisan queue:work` (antrean `database`, maks. 3 percobaan, worker diganti tiap jam).
  Notifikasi (tugas/materi baru ke semua siswa, nilai, ringkasan jawaban masuk, pengingat) dibuat
  di sini, bukan saat request. Bila container ini mati, notifikasi menumpuk di tabel `jobs` dan
  terkirim setelah worker hidup lagi.
- `scheduler` — `php artisan schedule:work`; tiap jam menjalankan `tugas:umumkan`, `materi:umumkan`
  (mengumumkan item yang baru terlihat siswa) dan `tugas:pengingat-tenggat`.
- `gotenberg` — konversi berkas Office (doc, docx, ppt, pptx, xls, xlsx, odt, odp, ods) ke PDF untuk
  pratinjau lampiran (`gotenberg/gotenberg:8.40.0-libreoffice`, hanya di `dev-net` sebagai
  `http://gotenberg:3000`, env `GOTENBERG_URL`; tanpa port ke host). Dipanggil oleh worker `queue`, bukan
  saat request. Bila mati, pratinjau tetap `menunggu`/`gagal` dan berkas asli tetap bisa diunduh.

```bash
docker compose ps                                   # status app, queue, scheduler, gotenberg
docker compose logs -f queue scheduler              # log worker dan scheduler
docker compose exec app php artisan schedule:list   # jadwal dan waktu jalan berikutnya
docker compose exec app php artisan queue:failed    # job gagal (setelah 3 percobaan)
docker compose exec app php artisan queue:retry all # ulangi job gagal
docker compose exec app php artisan tugas:pengingat-tenggat   # jalankan manual (aman diulang)
docker compose exec app php artisan lampiran:pratinjau --dry-run  # hitung lampiran Office lama tanpa pratinjau
docker compose exec app php artisan lampiran:pratinjau            # antrekan pratinjaunya (aman diulang)
docker compose exec app php artisan lampiran:pratinjau --ulang    # ikut ulangi yang gagal/macet menunggu
```

Email tidak benar-benar dikirim; isinya (termasuk tautan verifikasi) ditulis ke
`storage/logs/laravel.log`. Passkey hanya berfungsi lewat `localhost`, bukan
`127.0.0.1`.

## Pengujian

Jalankan `npm run build` lebih dulu; test halaman membutuhkan hasil build.

```bash
docker compose exec app php artisan test    # test saja (Unit, Feature, Modules)
docker compose exec app composer test       # + Pint dan PHPStan
```

Test memakai SQLite in-memory dan tidak menyentuh MySQL: `phpunit.xml` menimpa
variabel environment container, dan `tests/TestCase.php` menghentikan test bila
koneksinya bukan SQLite in-memory.

File `.env` berisi rahasia dan tidak boleh di-commit.
