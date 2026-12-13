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
├── Slots/                      # komponen yang disisipkan ke UI core (opsional), mis. Header.vue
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
| Provider        | `"providers"` di module.json didaftarkan otomatis (mis. binding, prop Inertia bersama)                       |
| Seeder wajib    | `"seeders"` di module.json dijalankan `DatabaseSeeder` setelah peran dan admin awal                          |
| Slot UI         | `Slots/{Nama}.vue` dirender core lewat `<ModuleSlot name="{Nama}" />` (`Header`, `Dashboard`)                |
| Menu sidebar    | `"menu"` di module.json, disaring permission di server, dibagikan lewat prop `menu`                          |
| Permission      | `"permissions"` di module.json, disinkronkan oleh `php artisan permission:sync-modules`                      |
| Wayfinder       | plugin memantau `app/**/Http/**/*.php`; hasil di `resources/js/actions/App/Http/Modules/...`                 |
| Vite refresh    | `app/Http/Modules/*/routes/**` ikut memicu reload                                                            |
| Alias           | `@modules/*` → `app/Http/Modules/*` (vite.config.ts + tsconfig.json)                                         |
| Kualitas kode   | Pint & PHPStan (`app/`), `vp check` & `vue-tsc` (tsconfig `include`) mencakup modul                          |

**Slot UI.** Layout dan halaman core tidak mengimpor komponen modul. Core menyediakan titik sisip
`<ModuleSlot name="Header" />` (header aplikasi) dan `<ModuleSlot name="Dashboard" />` (atas
dashboard); setiap modul yang punya `Slots/Header.vue` atau `Slots/Dashboard.vue` ikut dirender.
Komponen slot memutuskan sendiri kapan tampil (mis. dari prop bersama milik modulnya).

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
    "policies": {},
    "providers": [],
    "seeders": []
}
```

- `icon`: nama ikon di `resources/js/lib/moduleIcons.ts` (tambahkan di sana bila belum ada).
- `menu[].permission`: item disembunyikan bila pengguna tidak memilikinya.
- `permissions.*.roles`: peran yang mendapat permission itu. **Admin selalu mendapat semua permission.**
- `policies`: hanya untuk model di luar modul, mis. `"App\\Models\\User": "App\\Http\\Modules\\Pengguna\\Policies\\UserPolicy"`.
- `providers`: service provider modul (FQCN). Dipakai bila modul perlu mendaftarkan sesuatu saat
  boot, mis. modul Periode membagikan prop Inertia `periode` lewat `Inertia::share()` sehingga
  `HandleInertiaRequests` (core) tidak perlu mengenal modul.
- `seeders`: seeder **wajib** (FQCN) yang ikut dijalankan `DatabaseSeeder`, urut sesuai urutan
  modul. Harus idempoten dan aman untuk produksi. Seeder data contoh tetap dijalankan manual.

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

## Konvensi tabel domain (UUID, soft delete)

Ringkasan aturan dari `docs/RENCANA-LMS.md` dan alat bantunya di core:

- **Model**: pakai trait `App\Models\Concerns\IsDomainModel` (= `HasUuids` UUID v7 +
  `CascadesSoftDeletes`, yang sudah memuat `SoftDeletes`; jangan tambahkan `SoftDeletes` lagi).
  `App\Models\User` juga memakainya.
- **Migration**: `$table->uuid('id')->primary()`, `$table->softDeletes(precision: 6)`, foreign key ke
  tabel domain/`users` dengan `foreignUuid('x_id')->constrained(...)->restrictOnDelete()`.
- **Unik untuk data aktif**: `$table->uniqueActive('kolom')` atau
  `$table->uniqueActive(['course_id', 'user_id'])` (macro dari
  `App\Support\Database\UniqueActive`). Macro menambah kolom generated virtual
  `not_deleted` (`CASE WHEN deleted_at IS NULL THEN 1 ELSE NULL END`, sekali per tabel) dan
  index unik `(kolom..., not_deleted)`. Teruji di MySQL 8.4 dan SQLite. Validasi Form Request
  memakai `Rule::unique(Model::class)->withoutTrashed()`. Bila data yang sama dimasukkan lagi
  (mis. anggota course), service memulihkan baris lama alih-alih membuat baris baru.
- **Hapus berantai**: di model induk, kembalikan nama relasi HasMany/HasOne/MorphMany/MorphOne
  dari `cascadeSoftDeletes()`:

    ```php
    public function cascadeSoftDeletes(): array
    {
        return ['sections', 'members'];
    }
    ```

    `delete()` men-soft-delete induk dan semua turunan (berulang ke cucu) dalam satu transaksi
    dengan `deleted_at` yang sama; `restore()` hanya memulihkan turunan yang `deleted_at`-nya
    sama dengan induk. Turunan yang dihapus lebih dulu tetap terhapus. `forceDelete()` tidak
    berantai dan ditolak foreign key bila masih ada turunan.

    `deleted_at` berpresisi **mikrodetik**: migration memakai `softDeletes(precision: 6)` dan
    model memakai cast `App\Models\Casts\PreciseTimestamp` (dipasang otomatis oleh
    `CascadesSoftDeletes`), yang selalu menyimpan format `Y-m-d H:i:s.u`. Restore membandingkan
    nilai persis (`=`), teruji di MySQL 8.4 (`TIMESTAMP(6)`) dan SQLite, sehingga turunan yang
    dihapus sendiri pada detik yang sama dengan induk tidak ikut dipulihkan. Tabel domain baru
    wajib memakai `softDeletes(precision: 6)` (stub `make:module` sudah begitu); `created_at` dan
    `updated_at` tetap presisi detik.
    Paket pihak ketiga tidak dipakai karena `askedio/laravel-soft-cascade` memulihkan semua
    turunan terhapus tanpa melihat timestamp, sementara paket lain tidak mendukung restore atau
    Laravel 13.

- **Dikecualikan** (tetap `id()` bigint, tanpa soft delete): tabel sistem bawaan, `passkeys`,
  dan tabel Spatie. Kolom yang merujuk user tetap UUID (`sessions.user_id`,
  `passkeys.user_id`, `model_has_roles.model_id`, `model_has_permissions.model_id`).
- **Frontend**: id bertipe `string`; Wayfinder menerima UUID apa adanya
  (`UserController.edit(user.id)`).

### Pengguna terhapus

Menghapus pengguna (modul Pengguna atau "hapus akun" di pengaturan profil) adalah soft delete:
peran tetap tersimpan, semua sesi di tabel `sessions` dihapus, dan token "ingat saya" diganti.
Akun terhapus tidak bisa login (kata sandi, sesi lama, cookie "ingat saya", maupun passkey).
Admin dengan permission `pengguna.pulihkan` melihatnya lewat filter status **Terhapus** dan
dapat memulihkannya; akun admin hanya bisa dipulihkan oleh admin. Pemulihan ditolak bila
email-nya kini dipakai akun aktif lain. Membuat akun baru atau mengganti email ke email milik
akun terhapus ditolak dengan arahan untuk memulihkan akun lama (tidak dibuat baris kedua).

## Membuat modul baru

```bash
php artisan make:module Kelas --group=Akademik
```

Generator membuat kerangka lengkap: module.json, route, controller, request,
model, policy, service, `Pages/Index.vue`, migration, factory, seeder, dan
feature test. Kerangka sudah mengikuti konvensi tabel domain: model memakai
`IsDomainModel`, migration memakai UUID + `softDeletes()` + `uniqueActive('name')`,
dan test memeriksa UUID, soft delete, serta keunikan data aktif. Langkah berikutnya:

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
middleware `EnsureUserIsActive` pada request berikutnya. Admin yang terhapus
(soft delete) tidak dihitung sebagai admin aktif.

`AdminSeeder` gagal dengan pesan jelas bila admin@mail.com sudah di-soft-delete:
akun tidak dibuat ulang sebagai baris kedua dan tidak dipulihkan diam-diam.

## Modul Periode (tahun ajaran)

Tabel `tahun_ajaran` (lihat `docs/RENCANA-LMS.md`). Admin mengelolanya di menu **Tahun Ajaran**
(permission `periode.lihat|tambah|ubah|hapus|pulihkan`, hanya admin).

- **Nama** berformat `TTTT/TTTT` dengan tahun kedua = tahun pertama + 1; unik di antara data aktif
  (`uniqueActive('nama')`). `mulai` harus sebelum `selesai`.
- **Tepat satu default.** Database menjamin paling banyak satu default aktif lewat kolom generated
  `default_marker` (`1` hanya untuk baris default yang belum dihapus) dengan index unik.
  `TahunAjaranService` menjaga "tepat satu": tahun ajaran pertama otomatis menjadi default,
  mengganti default melepas yang lama lalu memasang yang baru dalam satu transaksi berkunci,
  default tidak bisa dihapus sebelum tahun ajaran lain dijadikan default, dan pemulihan tidak
  pernah menjadikan default.
- **Hapus berantai**: `TahunAjaran::cascadeSoftDeletes()` masih kosong; tahap 3 menambahkan relasi
  `courses` di sana.
- **Periode aktif per sesi**: `App\Http\Modules\Periode\Services\PeriodeAktif` adalah satu-satunya
  penentu periode aktif dan API untuk modul lain (`get()`, `id()`, `isDefault()`). Guru dan admin
  (permission `periode.pindah`) memakai pilihan di sesi (kunci `periode_aktif`) bila tahun
  ajarannya masih ada; selain itu default. Siswa selalu default (isi sesi diabaikan). Bila belum
  ada default hasilnya `null`. Hasil di-cache per request. Pilihan hilang saat logout karena sesi
  di-invalidate.
- Pindah: `POST /periode-aktif` (`tahun_ajaran_id`), kembali ke default: `DELETE /periode-aktif`.
- Prop Inertia bersama `periode`: `active` (`id`, `nama`, `is_default`), `is_default`, `can_switch`,
  `can_manage`, dan `options` (hanya untuk yang boleh pindah). UI: `Slots/Header.vue` (selalu
  tampil di header, bertanda "bukan default") dan `Slots/Dashboard.vue`.
- Seeder wajib `TahunAjaranSeeder` membuat 2026/2027 (default bila belum ada default) dan
  2025/2026; idempoten, tidak membuat ulang tahun ajaran yang sudah dihapus, dan tidak pernah
  mengubah default yang sudah ada.
