# Arsitektur Modul LMS Skanida

LMS Skanida memakai arsitektur **modular monolith**: satu aplikasi Laravel,
tetapi setiap fitur (Pengguna, Kelas, Materi, Tugas, …) hidup di foldernya
sendiri di `app/Http/Modules/{Modul}` dan ditemukan otomatis. Pola ini diadopsi
dari proyek internal provita-web, disesuaikan dengan Laravel 13, Inertia 3,
Vue 3 + TypeScript, Wayfinder, dan Vite+.

## Struktur satu modul

```
app/Http/Modules/Kelas/
├── module.json                 # identitas, menu sidebar, permission, policy tambahan
├── routes/
│   ├── web.php                 # otomatis: middleware web + auth + verified
│   └── api.php                 # opsional: prefix /api, nama "api.", middleware api
├── Controllers/                # tipis: otorisasi + validasi + panggil Service
├── Requests/                   # FormRequest
├── Models/                     # Eloquent model milik modul
├── Policies/                   # Models\Kelas => Policies\KelasPolicy (otomatis)
├── Services/                   # logika bisnis; API publik modul untuk modul lain
├── Pages/                      # halaman Inertia: Inertia::render('Kelas::Index')
├── Components/                 # komponen Vue khusus modul (opsional)
├── Console/                    # Artisan command modul (otomatis terdaftar)
├── Database/
│   ├── Migrations/             # ikut `php artisan migrate`
│   ├── Factories/              # Models\Kelas => Database\Factories\KelasFactory
│   └── Seeders/                # data contoh, dijalankan manual
└── Tests/Feature/              # testsuite "Modules"
```

Namespace mengikuti folder: `App\Http\Modules\Kelas\...`.

## Yang ditangani otomatis

`App\Providers\ModuleServiceProvider` + `App\Support\Modules\ModuleRegistry`
memindai setiap folder yang memiliki `module.json`:

| Bagian          | Cara kerja                                                                                                   |
| --------------- | ------------------------------------------------------------------------------------------------------------ |
| Route           | `routes/web.php` (web, auth, verified) dan `routes/api.php` (prefix `api`, nama `api.`)                      |
| Migration       | `Database/Migrations` didaftarkan ke migrator                                                                |
| Policy          | guesser `Models\X` → `Policies\XPolicy`; model di luar modul lewat `"policies"` di module.json               |
| Factory         | guesser `Models\X` → `Database\Factories\XFactory` (stub juga memakai atribut `#[UseFactory]`/`#[UseModel]`) |
| Command         | setiap kelas `Console/*.php` turunan `Illuminate\Console\Command`                                            |
| Halaman Inertia | `"Modul::Halaman"` → `app/Http/Modules/Modul/Pages/Halaman.vue` (lazy `import.meta.glob` di `app.ts`)        |
| Test halaman    | namespace view-finder Inertia, sehingga `assertInertia()->component('Kelas::Index')` mengecek filenya        |
| Menu sidebar    | `"menu"` di module.json, disaring permission di server, dibagikan lewat prop `menu`                          |
| Permission      | `"permissions"` di module.json, disinkronkan oleh `php artisan permission:sync-modules`                      |
| Wayfinder       | plugin memantau `app/**/Http/**/*.php`; hasil di `resources/js/actions/App/Http/Modules/...`                 |
| Vite refresh    | `app/Http/Modules/*/routes/**` ikut memicu reload                                                            |
| Alias           | `@modules/*` → `app/Http/Modules/*` (vite.config.ts + tsconfig.json)                                         |
| Kualitas kode   | Pint & PHPStan (`app/`), `vp check` & `vue-tsc` (tsconfig `include`) mencakup modul                          |

Menghapus folder modul berarti route, menu, halaman, dan migration-nya ikut
hilang (tabel di database tetap ada; buat migration penghapusan bila perlu).

## module.json

```json
{
    "name": "Kelas",
    "label": "Kelas",
    "icon": "school",
    "order": 100,
    "menu": [
        {
            "label": "Kelas",
            "route": "kelas.index",
            "permission": "kelas.lihat",
            "group": "Akademik"
        }
    ],
    "permissions": {
        "kelas.lihat": { "label": "Lihat kelas", "roles": ["guru", "siswa"] },
        "kelas.ubah": { "label": "Ubah kelas", "roles": ["guru"] }
    },
    "policies": {}
}
```

- `icon`: nama ikon di `resources/js/lib/moduleIcons.ts` (tambahkan di sana bila belum ada).
- `menu[].permission`: item disembunyikan bila pengguna tidak memilikinya.
- `permissions.*.roles`: peran yang mendapat permission itu. **Admin selalu mendapat semua permission.**
- `policies`: hanya untuk model di luar modul, mis. `"App\\Models\\User": "App\\Http\\Modules\\Pengguna\\Policies\\UserPolicy"`.

## Aturan

1. **Modul memakai core, core tidak memakai modul.** Core = `app/Models`,
   `app/Services`, `app/Enums`, `app/Concerns`, komponen `resources/js/components`.
   Bila core butuh sesuatu dari modul, pindahkan hal itu ke core.
2. **Lintas modul lewat Service atau event**, bukan dengan memakai model,
   tabel, atau controller modul lain secara langsung. Contoh: modul Tugas
   memanggil `KelasService::siswaDiKelas($kelas)`, bukan query tabel `kelas`.
3. **Foreign key satu arah.** Modul yang lebih "hilir" boleh merujuk tabel
   modul hulu atau tabel core (`users`), tidak sebaliknya. Hindari siklus
   (Kelas → Tugas → Kelas). Migration modul hilir harus berjalan setelah hulu
   (perhatikan timestamp nama file).
4. **Otorisasi di server.** Setiap aksi controller memanggil policy
   (`Gate::authorize(...)`) yang memeriksa permission. Menyembunyikan tombol di
   UI hanya kenyamanan; prop `auth.permissions` dan `auth.roles` tidak boleh
   menjadi satu-satunya pengaman.
5. **Setiap modul punya test** di `Tests/Feature`, minimal: tamu diarahkan ke
   login, pengguna tanpa permission ditolak (403), dan alur utama berhasil.
6. **Penamaan:** nama modul dalam bahasa Indonesia StudlyCase (`Pengguna`,
   `MataPelajaran`); identifier kode dalam bahasa Inggris (`UserController`,
   `UserService`); teks untuk pengguna dalam bahasa Indonesia.
7. Komponen UI memakai `resources/js/components/ui` (shadcn-vue bawaan starter kit).

## Membuat modul baru

```bash
php artisan make:module Kelas --group=Akademik
```

Generator membuat kerangka lengkap: module.json, route, controller, request,
model, policy, service, `Pages/Index.vue`, migration, factory, seeder, dan
feature test. Langkah berikutnya:

1. Sesuaikan migration, model, request, dan halaman.
2. Isi `roles` di module.json bila guru/siswa perlu akses.
3. `php artisan migrate` lalu `php artisan permission:sync-modules`.
4. `npm run dev` (Wayfinder membuat `@/actions/App/Http/Modules/Kelas/...`).
5. `php artisan test --testsuite=Modules`.

Seeder data contoh dijalankan manual:
`php artisan db:seed --class="App\Http\Modules\Kelas\Database\Seeders\KelasSeeder"`.

## Peran dan permission

Memakai [spatie/laravel-permission](https://spatie.be/docs/laravel-permission).

- Peran: `admin`, `guru`, `siswa` (enum `App\Enums\Role`, konfigurasi `config/roles.php`).
- Permission dideklarasikan di module.json dengan format `modul.aksi`
  (`pengguna.lihat`, `kelas.ubah`).
- `php artisan permission:sync-modules` membuat peran dan permission secara
  **idempoten dan deklaratif**: permission setiap peran disamakan persis dengan
  deklarasi; admin mendapat semua permission. `--prune` menghapus permission
  yang tidak lagi dideklarasikan. `RolePermissionSeeder` memanggil command ini.
- Di kode: `$user->can('kelas.ubah')`, `$user->hasRole('guru')`, `$user->isAdmin()`.
- Di frontend: `page.props.auth.roles`, `page.props.auth.permissions` (hanya untuk tampilan).

### Tidak ada pendaftaran mandiri

Fitur registrasi Fortify dimatikan: `/register` (GET maupun POST) mengembalikan
404 dan tidak ada tautan pendaftaran di halaman mana pun. Akun guru, siswa, dan
admin lain hanya dibuat oleh admin lewat modul Pengguna, sekaligus dengan
perannya. (Pendaftaran _passkey_ di pengaturan keamanan adalah fitur lain dan
tetap aktif.)

### Admin awal

`Database\Seeders\AdminSeeder` membuat akun **admin@mail.com** bernama
**Administrator** (konstanta di seeder). Kata sandinya hanya diambil dari
`SEED_ADMIN_PASSWORD` di `.env` lewat `config('roles.seed_admin_password')`;
tidak ada kata sandi bawaan dan seeder gagal dengan pesan jelas bila nilainya
kosong. Seeder idempoten: bila akun sudah ada, kata sandi tidak diubah, hanya
peran admin dan status email terverifikasi yang dipastikan.
`DatabaseSeeder` menjalankan `RolePermissionSeeder` lalu `AdminSeeder`.
Repositori ini publik, jadi jangan pernah menulis kata sandi asli di file yang
di-commit. Setelah seeding, ganti kata sandi admin dan kosongkan kembali
`SEED_ADMIN_PASSWORD` di `.env`.

### Pengaman admin

`App\Services\AdminSafeguard` (core) dipakai modul Pengguna dan pengaturan profil:

- admin tidak bisa mencabut peran admin miliknya sendiri, menonaktifkan, atau
  menghapus dirinya (termasuk lewat menu hapus akun di pengaturan);
- admin aktif terakhir tidak bisa diturunkan, dinonaktifkan, atau dihapus;
- hanya admin yang boleh memberi/mencabut peran admin atau mengubah akun admin.

Akun yang dinonaktifkan (`users.deactivated_at`) otomatis dikeluarkan oleh
middleware `EnsureUserIsActive` pada request berikutnya.
