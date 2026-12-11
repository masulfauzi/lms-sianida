# LMS Skanida

Learning Management System (LMS) SMKN 2 Semarang. Saat ini berisi fondasi
proyek: starter kit Vue resmi Laravel (login, verifikasi email, 2FA, passkey,
pengaturan akun), arsitektur modul, peran admin/guru/siswa, dan modul Pengguna
(manajemen akun oleh admin). Belum ada fitur pembelajaran.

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

Buka <http://localhost:8000>. Setelah itu cukup:

```bash
docker compose up -d                        # menyalakan
docker compose logs -f app                  # melihat log
docker compose exec app npm run build       # setelah mengubah frontend
docker compose down                         # mematikan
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
