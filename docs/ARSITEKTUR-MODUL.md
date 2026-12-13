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
Atribut lain di `<ModuleSlot>` diteruskan sebagai prop ke komponen slot, dan `module="Materi"`
membatasi ke slot satu modul. Halaman modul hulu boleh memakai titik sisip yang sama untuk modul
hilir, mis. halaman course merender `SectionItem`, `SectionActions`, dan `CourseNav` (lihat Modul Materi).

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
- `seeders`: seeder (FQCN) yang ikut dijalankan `DatabaseSeeder`, urut sesuai urutan
  modul. Harus idempoten dan aman untuk produksi. Seeder data contoh hanya boleh didaftarkan di sini
  bila ia tidak melakukan apa pun di luar `APP_ENV=local` (contoh: `CourseDemoSeeder`).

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
- **Hapus berantai**: modul hilir mendaftarkan turunannya lewat
  `TahunAjaranService::registerChildren('courses', fn (TahunAjaran $t) => $t->hasMany(Course::class, ...))`
  dari service provider-nya (relasi dinamis `resolveRelationUsing` + `CascadesSoftDeletes::cascadeSoftDeletesTo()`).
  Periode tidak mengimpor kelas modul hilir sehingga dependensi tetap satu arah (Course → Periode);
  `TahunAjaran::cascadeSoftDeletes()` hanya berisi turunan milik modul Periode sendiri (saat ini kosong).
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

## Modul Course

Tabel `courses`, `course_members`, `course_sections` (lihat `docs/RENCANA-LMS.md`). Menu **Course**
(grup Akademik). Logika di `CourseService` (tampil, buat, kode gabung), `CourseMemberService`
(anggota, gabung dengan kode), dan `CourseSectionService` (section, urutan). Modul hilir (Materi,
Tugas) memakai `CourseService::isVisibleTo()`, `canManage()`, `isSiswaMember()`, dan `siswaOf()`.

- **Permission** (module.json): `course.lihat` (guru, siswa), `course.tambah`, `course.ubah`,
  `course.anggota`, `course.section` (guru), `course.gabung` (siswa); khusus admin: `course.semua`
  (lihat dan kelola semua course di periode aktif), `course.hapus`, `course.pulihkan`.
- **Tampil** (satu aturan untuk daftar dan URL langsung, `CourseService::visibleQuery()` dan
  `isVisibleTo()`): admin semua course di periode aktif sesinya; guru course yang ia ajar (anggota
  guru aktif) di periode aktif sesinya, termasuk draft; siswa course terbit tempat ia anggota siswa
  aktif di periode default. Course di luar aturan ini dijawab **404** di semua route (tidak membocorkan
  keberadaannya); terlihat tetapi tidak boleh dikelola dijawab **403**. Form Request memeriksa
  otorisasi sebelum validasi.
- **Kelola**: guru hanya course yang ia ajar (termasuk di periode lama setelah pindah periode;
  semua perubahan diizinkan), admin semua course di periode aktif sesinya. Hapus/pulihkan course
  hanya admin; hapus berantai ke anggota dan section, dan ikut terhapus/dipulihkan bersama tahun
  ajarannya.
- **Buat course**: pada periode aktif sesi. Guru pembuat otomatis menjadi anggota guru; admin wajib
  memilih minimal satu guru pengampu. Status `draft`/`terbit`/`arsip`.
- **Kode gabung**: 7 karakter dari `ABCDEFGHJKMNPQRSTUVWXYZ23456789` (tanpa 0/O/1/I/L), unik di
  antara course aktif (`uniqueActive`), tidak peka huruf besar/kecil dan spasi/tanda hubung saat
  diketik. Guru dapat membuat ulang kode dan mematikan `gabung_aktif`. Bila course dipulihkan dan
  kodenya sudah dipakai course aktif lain, kodenya diganti otomatis.
- **Gabung dengan kode** (siswa): hanya course terbit, `gabung_aktif`, di periode default. Pesan gagal
  seragam. Rate limit: 5 percobaan per menit per akun dan 30 percobaan gagal per menit per IP. Sudah
  anggota: tanpa perubahan (pesan info). Pernah dikeluarkan: baris lama dipulihkan.
- **Anggota**: guru/admin menambahkan akun aktif (belum dihapus/dinonaktifkan) berperan siswa atau
  guru; mengeluarkan = soft delete; menambahkan lagi memulihkan baris lama dengan `peran`,
  `cara_masuk`, `ditambahkan_oleh`, dan `bergabung_pada` diperbarui sesuai cara masuk terakhir. Guru
  terakhir tidak bisa dikeluarkan.
- **Section**: urutan `urutan` (naik/turun, dinormalkan 1..n di server), `tampil`, dan `tampil_mulai`.
  Siswa hanya melihat section yang tampil dan sudah dibuka; guru/admin melihat semua dengan tanda.
- **Slot** `Dashboard.vue`: "Course saya" (prop `courseSaya`, hanya dihitung di dashboard).
- **Data demo** `CourseDemoSeeder` (didaftarkan di `seeders`, ikut `php artisan db:seed`): hanya
  berjalan bila `APP_ENV=local` dan `SEED_ADMIN_PASSWORD` terisi (dipakai sebagai kata sandi akun
  demo; tidak ada kata sandi bawaan). Membuat `guru.demo@mail.com`, `siswa1.demo@mail.com`,
  `siswa2.demo@mail.com` (kata sandi akun yang sudah ada tidak diubah, akun terhapus tidak dibuat ulang)
  dan course "Course Demo" (kode `DEMO-01`, terbit) di periode default dengan dua section dan kedua
  siswa sebagai anggota. Idempoten; course demo yang pernah ada (termasuk terhapus) tidak dibuat ulang.

- **Salin course** (docs/RENCANA-FITUR-2.md Tahap D): kartu "Salin ke tahun ajaran…" di Pengaturan course
  (`POST /course/{course}/salin`, `course.salin`; permission `course.salin`: guru, admin semua; policy `copy` =
  aturan kelola course). Tujuan: tahun ajaran mana saja yang belum dihapus (termasuk yang sekarang dan yang lalu);
  nama (bawaan nama asal) dan kode baru opsional. Guru yang menyalin menjadi satu-satunya guru course baru (guru
  pendamping tidak ikut); admin wajib memilih guru (akun guru aktif). Form menampilkan pergeseran tanggal
  ("Tanggal digeser +365 hari").
    - **Hasil**: course baru `draft`, kode gabung baru, `gabung_aktif`, deskripsi, dan cover (berkas disalin di disk
      `public`; cover yang berkasnya hilang tidak ikut) sesuai asal, `disalin_dari` = course asal
      (FK `nullOnDelete`: catatan asal saja; soft delete tidak menyentuhnya). Section aktif (judul, deskripsi,
      urutan, tampil, `tampil_mulai` digeser), materi (semua isian, `terbit` tetap, `diumumkan_pada` dikosongkan
      sehingga diumumkan pemindai tiap jam saat course terlihat siswa), tugas (semua pengaturan, selalu draf,
      `dibuka_pada`/`tenggat`/`batas_terlambat` digeser, `diumumkan_pada` dikosongkan), lampiran keduanya (berkas
      fisik disalin ke path acak baru di disk yang sama; `dibuat_oleh`/`diunggah_oleh` tetap pembuat asli). Tidak
      disalin: siswa, jawaban, nilai, catatan baca, pengingat, notifikasi, dan item/section terhapus.
    - **Geser tanggal**: selisih hari kalender `mulai` tujuan − asal, ditambahkan sebagai hari utuh di WIB (jam
      dinding tetap; bisa negatif). Contoh 2027/2028 → 2028/2029 = +366 hari.
    - **Antrean**: job `Jobs\CopyCourse` (`$tries = 1`: salinan membuat course baru sehingga mengulang setelah
      kegagalan yang tidak pasti bisa menggandakan; kegagalan atomik, pengguna cukup mengirim ulang). Database di
      satu transaksi; berkas yang ditulis dicatat (`Support\CopiedFiles`) dan dihapus bila transaksi gagal. Hasil
      dikirim lewat notifikasi `course.salinan` (jenis milik Course): berhasil = tautan ke pengaturan course baru
      (course baru hanya terlihat setelah pindah ke periode tujuannya), gagal = alasan (pesan umum untuk kesalahan
      tak terduga, yang dilaporkan ke log). Course asal yang dihapus sebelum job berjalan = gagal, tanpa salinan.
    - **Kiriman ganda**: penanda cache per (course asal, pengguna) dipasang atomik (`Cache::add`, kedaluwarsa 1 jam)
      dan dilepas saat job selesai/gagal; kiriman kedua selama diproses ditolak.
    - **Titik sambung**: modul hilir mengimplementasikan `Contracts\CourseCopySource` dan mendaftar
      `CourseCopyService::register('Materi', MaterialCourseCopy::class)`; sumber dipanggil urut nama di dalam
      transaksi dengan `Support\CourseCopy` (peta section, `shift()`, `copyAttachments()`). Lampiran disalin lewat
      `AttachmentService::duplicate()`; kait `AttachmentService::afterDuplicate()` untuk berkas turunan (mis.
      pratinjau Tahap E) wajib mencatat berkas barunya lewat `$track($disk, $path)`.
    - Halaman course menampilkan "Disalin dari {course} ({tahun ajaran})" kepada pengelola course (tidak kepada siswa).

### Titik sambung Course untuk modul hilir

Course tidak mengimpor kelas Materi/Tugas; modul hilir mendaftar dari service provider-nya:

- **Hapus berantai section**: `CourseSectionService::registerChildren('materials', fn (CourseSection $s) => $s->hasMany(Material::class, 'section_id'))`
  (pola sama dengan `TahunAjaranService::registerChildren()`).
- **Isi section, satu ruang `urutan`**: modul mengimplementasikan
  `App\Http\Modules\Course\Contracts\SectionItemSource` (`itemsFor()` satu query untuk semua section,
  `positions()`, `reposition()`) lalu `SectionItemService::register('Materi', MaterialSectionItems::class)`.
  Halaman course menggabungkan item semua modul per section, mengurutkannya (`urutan`, modul, id), dan
  merender setiap item lewat `Slots/SectionItem.vue` milik modul `item.modul` (prop `item`, `first`,
  `last`). Item baru dibuat lewat `SectionItemService::append($section, fn (int $urutan) => ...)` dan
  dipindah lewat `move($section, 'Materi', $id, 'naik'|'turun')`; keduanya di transaksi yang mengunci
  baris section, menormalkan urutan lintas modul menjadi 1..n. Tugas (tahap 5) cukup mendaftarkan
  sumbernya sendiri.
- **Slot halaman course**: `SectionActions` (tombol di bawah tiap section, prop `courseId`,
  `sectionId`) dan `CourseNav` (tab tambahan, prop `courseId`, `active`).

## Lampiran (core)

Tabel `attachments` (polimorfik UUID) dipakai materi, tugas, dan jawaban siswa, sehingga model,
layanan, dan route unduhnya ada di core:

- `App\Models\Attachment` + trait `App\Models\Concerns\HasAttachments` (relasi `attachments()`;
  tambahkan `'attachments'` ke `cascadeSoftDeletes()` pemilik).
- **Morph map** alias pendek, tidak ada nama kelas di database:
  `AttachmentService::registerAttachable('materi', Material::class)` dari provider modul. Menyimpan
  lampiran untuk model yang belum terdaftar ditolak (`LogicException`). Morph map tidak di-_enforce_
  karena pivot Spatie (`model_has_roles`) sudah menyimpan nama kelas `App\Models\User`.
- **Penyimpanan**: disk `lampiran` (`storage/app/private/lampiran`, `serve` mati), path
  `Y/m/{40 karakter acak}` tanpa ekstensi; nama asli (dibersihkan dari `/`, `\`, karakter kontrol) di
  `nama_asli`; `mime` hasil deteksi isi (finfo). Path dan disk tidak pernah dikirim ke browser.
- **Validasi** `App\Rules\AllowedAttachment` (lewat `AttachmentService::fileRules()`): ekstensi di
  `config/lampiran.php` `ekstensi` (env `LAMPIRAN_EKSTENSI`, bawaan pdf, ppt(x), doc(x), xls(x), odt, odp,
  ods, txt, jpg, jpeg, png, gif, webp, zip, mp4), ukuran `maks_kb` (env `LAMPIRAN_MAKS_KB`, bawaan
  20 MB), dan MIME hasil deteksi harus cocok dengan daftar `mime` untuk ekstensi itu (Content-Type
  dari browser diabaikan). Maks. `maks_per_unggah` berkas per unggahan (bawaan 10). Batas PHP di
  `docker/php/uploads.ini` (image dev).
- **Unduh** `GET /lampiran/{attachment}` (`lampiran.unduh`): `AttachmentPolicy` meneruskan ke ability
  `downloadAttachments` pada policy pemilik (mis. `MaterialPolicy`: sama dengan melihat materi); pemilik
  terhapus atau tidak boleh dilihat = 404. Header: `Content-Disposition` dengan nama asli (RFC 6266,
  `filename*` UTF-8 + cadangan ASCII), `inline` hanya untuk PDF dan gambar (selain itu `attachment` dengan
  `Content-Type: application/octet-stream`), `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`.
- **Hapus**: soft delete, berkas (dan pratinjaunya) tetap di disk; `forceDelete()` menghapus berkas dan
  pratinjaunya. Belum ada prune.

### Pratinjau PDF (Tahap E)

- **Konversi**: berkas berekstensi `config/pratinjau.php` `ekstensi` (env `PRATINJAU_EKSTENSI`, bawaan doc, docx,
  ppt, pptx, xls, xlsx, odt, odp, ods; dicocokkan dari `nama_asli`) diberi `pratinjau_status = menunggu` oleh
  `AttachmentService::store()`, lalu job `App\Jobs\ConvertAttachmentPreview` (setelah commit) mengirimnya ke
  `POST {GOTENBERG_URL}/forms/libreoffice/convert`. Gotenberg tidak pernah dipanggil di dalam request. Nama asli
  tidak dikirim (hanya `dokumen.{ekstensi}`). Kolom: `pratinjau_path`, `pratinjau_status` (null = tidak berlaku,
  `menunggu`/`siap`/`gagal`, enum `PreviewStatus`), `pratinjau_error` (alasan singkat, aman ditampilkan),
  `pratinjau_dibuat_pada`. PDF disimpan di disk yang sama dengan lampirannya, path `pratinjau/Y/m/{40 acak}`.
- **Batas**: input maks. `maks_input_kb` (20 MB; lebih besar = gagal tanpa dikirim), hasil maks. `maks_output_kb`
  (50 MB; unduhan dihentikan begitu lewat), hasil harus diawali `%PDF-`. Batas waktu HTTP `timeout` 55 dtk
  (Gotenberg `--api-timeout=60s`, job `timeout` 70 dtk, `retry_after` antrean 90 dtk).
- **Percobaan**: 3 kali (`percobaan`). Koneksi gagal/batas waktu/HTTP 5xx, 408, 429 = sementara, dicoba lagi
  setelah 30 lalu 120 dtk (`jeda`); HTTP 4xx lain (berkas rusak, terkunci kata sandi), 413, hasil bukan PDF,
  berkas asli hilang = permanen, langsung `gagal`. Percobaan terakhir menandai `gagal` dengan alasannya. Job
  idempoten: pratinjau `siap` tidak pernah ditimpa; job ganda membuang berkas kelebihannya.
- **Penayangan** `GET /lampiran/{attachment}/pratinjau` (`lampiran.pratinjau`): otorisasi sama persis dengan unduh
  (`Gate::authorize('download', $attachment)`), 404 bila belum siap; `inline`, `Content-Type: application/pdf`,
  `nosniff`, `Cache-Control: private, no-store`. `GET /lampiran/{attachment}/pratinjau/status` (JSON, throttle
  60/menit) untuk polling penampil. `Attachment::toClient()` mengirim `pratinjau` (status, pesan, url, status_url;
  tanpa path); PDF asli selalu `siap` dengan URL unduhnya sehingga ikut memakai penampil yang sama.
- **Siklus hidup**: soft delete menyimpan pratinjau; `forceDelete()` menghapusnya; `AttachmentService::duplicate()`
  tidak menyalin kolom pratinjau, kait `afterDuplicate(..., 'pratinjau')` (didaftarkan `AppServiceProvider`)
  menyalin berkas pratinjau `siap` ke path acak baru (dicatat lewat `$track`) atau mengantrekan konversi baru.
- **Penampil**: `components/AttachmentPreview.vue` (menunggu: spinner + polling tiap 5 dtk maks. ±2 menit lalu
  tombol "Periksa lagi"; gagal: alasan; siap: penampil) dan `components/PdfViewer.vue` (pdfjs-dist, dimuat malas
  sebagai chunk terpisah bersama worker-nya; satu halaman per kali, navigasi, perbesar/perkecil, pas lebar).
  Tombol unduh berkas asli selalu ada. Dibuka dari tombol "Pratinjau" di `AttachmentList.vue` (tidak di form).
- **Backfill**: `php artisan lampiran:pratinjau [--dry-run] [--ulang]` mengantrekan lampiran Office (belum
  dihapus) yang belum punya status, per 200 baris; `--ulang` juga yang `gagal` dan yang macet `menunggu` > 1 jam.
  Yang `siap` tidak disentuh; aman diulang.
- **Gotenberg** (`compose.yaml`, service `gotenberg`): image `gotenberg/gotenberg:8.40.0-libreoffice` (varian tanpa
  Chromium) di `dev-net`, tanpa port ke host, `http://gotenberg:3000`. Dimatikan: `downloadFrom`, webhook, route
  `pdfengines` (gabung/pisah/enkripsi), metrik Prometheus; LibreOffice dilarang mengambil URL privat maupun publik
  dari dalam dokumen. LibreOffice dinyalakan ulang tiap 10 konversi, antrean maks. 10, badan permintaan maks.
  25 MB, memori 1 GB, 1 CPU, `cap_drop: ALL`, `no-new-privileges`.

## Teks berformat

`App\Services\RichTextSanitizer` (symfony/html-sanitizer) menyanitasi HTML di server sebelum disimpan.
Daftar putih: `p br strong b em i u s code pre blockquote h2 h3 h4 ul ol[start] li hr a[href title]`;
tautan hanya http/https/mailto dan selalu `target="_blank" rel="noopener noreferrer nofollow"`; atribut
lain dan elemen lain (script, iframe, img, svg, style, form, …) dibuang. Editor frontend: Tiptap
(`@tiptap/vue-3` + StarterKit) di `resources/js/components/RichTextEditor.vue` (core, dipakai Materi dan Tugas),
dibatasi ke elemen yang sama. Tampilkan hanya HTML yang sudah disanitasi server (`RichTextContent.vue`). Komponen
bersama lain di core: `AttachmentList.vue`, `resources/js/lib/format.ts`, tipe `AttachmentItem`/`LampiranConfig`
(`@/types`), dan `Attachment::toClient()` untuk bentuk data lampiran di halaman.

## Modul Materi

Tabel `materials` dan `material_views` (lihat `docs/RENCANA-LMS.md`). Tanpa menu sidebar: materi
dikelola dari halaman course. Logika di `MaterialService` (buat, ubah, urutan, terbit, hapus/pulihkan,
berkas), `MaterialViewService` (dibuka/selesai), dan `MaterialTrackingService`.

- **Permission**: `materi.lihat` (guru, siswa), `materi.kelola` (guru), `materi.tracking` (guru); admin
  semua.
- **Tampil** (`MaterialPolicy`, di atas aturan tampil course): guru course dan admin melihat dan
  mengelola semua materi, termasuk di periode lama; siswa anggota hanya materi `terbit` di section yang
  tampil dan sudah dibuka. Selain itu 404 (juga untuk unduh lampirannya); terlihat tetapi tidak boleh
  dikelola 403.
- **Jenis**: `teks` (isi wajib, disanitasi), `file` (minimal satu lampiran; lampiran terakhir tidak bisa
  dilepas), `tautan` (http/https), `video` (YouTube/Vimeo saja; ditampilkan lewat
  `youtube-nocookie.com/embed` atau `player.vimeo.com/video/{id}?dnt=1`, `Support\VideoEmbed`). `isi`
  opsional untuk jenis selain teks (keterangan). Jenis tidak bisa diubah setelah dibuat. Materi baru
  berstatus draf kecuali dicentang terbit.
- **Dibuka/selesai**: siswa anggota yang membuka halaman materi mencatat `pertama_dibuka` (sekali) dan
  `terakhir_dibuka`; guru/admin tidak dicatat. "Tandai selesai" mengisi/mengosongkan `selesai_pada`.
  Satu baris aktif per (materi, siswa) (`uniqueActive`); baris terhapus dipulihkan, bukan diduplikasi.
- **Tracking**: per materi, semua siswa anggota aktif dengan status belum/dibuka/selesai dan jumlahnya;
  progress per siswa per course = materi selesai / materi terbit di section yang terlihat siswa. Jumlah
  query tetap (tanpa N+1).
- **Hapus berantai**: section → materi → lampiran dan catatan baca; materi terhapus dipulihkan dari tab
  **Materi terhapus** (hanya bila section-nya masih ada).
- **Data demo** `MateriDemoSeeder` (hanya `APP_ENV=local`): satu materi teks dan satu materi tautan di
  section pertama course demo; dilewati bila course demo sudah punya materi.

## Modul Tugas

Tabel `assignments` dan `submissions` (lihat `docs/RENCANA-LMS.md`). Tanpa menu sidebar: tugas dikelola dari
halaman course. Logika di `AssignmentService` (buat, ubah, urutan, terbit, hapus/pulihkan, berkas instruksi),
`SubmissionService` (satu-satunya penulis `submissions`: jawaban, nilai, pengembalian) dan
`AssignmentTrackingService` (tracking, rekap, dashboard). Tugas hanya bergantung pada Course dan lampiran core;
tidak mengimpor kelas Materi (integrasi keduanya diuji di `tests/Feature/Modules`).

- **Permission**: `tugas.lihat` (guru, siswa), `tugas.kelola` (guru: buat/ubah/urutkan/terbit/hapus/berkas),
  `tugas.nilai` (guru: tracking, lihat jawaban, menilai, mengembalikan, rekap), `tugas.kumpul` (siswa); admin semua.
- **Tampil** (`AssignmentPolicy`, di atas aturan tampil course): guru course dan admin melihat dan mengelola semua
  tugas, termasuk di periode lama; siswa anggota hanya tugas `terbit` di section yang tampil dan sudah dibuka,
  setelah `dibuka_pada`. Selain itu 404 (juga untuk unduh berkas instruksi); terlihat tetapi tidak boleh 403.
- **Lampiran**: alias morph `tugas` (berkas instruksi guru; unduh = boleh melihat tugas) dan `jawaban` (berkas
  siswa; unduh hanya siswa pemilik yang masih anggota dan masih boleh melihat tugasnya, guru course, admin;
  selain itu 404). Berkas jawaban dibatasi `jenis_file` tugas (irisan dengan `lampiran.ekstensi` global; kosong =
  semua ekstensi global) dan `maks_file` (kosong = `lampiran.maks_per_unggah`).
- **Isian tugas**: `cara_kumpul` file/teks/keduanya/luring; urutan waktu yang diisi wajib
  `dibuka_pada < tenggat < batas_terlambat`; `boleh_terlambat` butuh tenggat (batas terlambat opsional = tanpa batas);
  isian yang tidak relevan dikosongkan server (mis. luring tanpa jenis/maks berkas dan tanpa terlambat).
  `nilai_maks` bilangan bulat 1..1000 (bawaan 100) dan tidak bisa diturunkan di bawah nilai yang sudah diberikan;
  **nilai siswa boleh desimal** (maks. dua angka di belakang koma, `decimal(6,2)`) karena guru sering memberi
  nilai seperti 87,5. Instruksi disanitasi (`RichTextSanitizer`). Tugas baru berstatus draf kecuali dicentang terbit.
- **Status jawaban** (`Enums\SubmissionStatus`, dijaga `SubmissionService`):

    | Dari                  | Ke           | Oleh       | Syarat                                                      |
    | --------------------- | ------------ | ---------- | ----------------------------------------------------------- |
    | (tanpa baris) / belum | belum        | siswa      | simpan draf; jendela pengumpulan terbuka                    |
    | (tanpa baris) / belum | dikumpulkan  | siswa      | kumpulkan; jendela terbuka; isi sesuai `cara_kumpul`        |
    | dikumpulkan           | dikumpulkan  | siswa      | kumpul ulang (memperbarui jawaban); jendela terbuka         |
    | dikembalikan          | dikembalikan | siswa      | simpan draf revisi; **tanpa batas waktu**                   |
    | dikembalikan          | dikumpulkan  | siswa      | kumpul ulang revisi; **tanpa batas waktu**                  |
    | apa pun / tanpa baris | dinilai      | guru/admin | nilai 0..`nilai_maks` (juga tanpa jawaban dan tugas luring) |
    | dikumpulkan / dinilai | dikembalikan | guru/admin | tugas daring; komentar wajib; nilai dikosongkan             |

    Jendela pengumpulan = tugas daring, sudah dibuka, dan belum melewati `tenggat` (atau `batas_terlambat` bila boleh
    terlambat; tanpa batas bila tanpa tenggat atau boleh terlambat tanpa batas). Jawaban `dinilai` tidak bisa diubah
    siswa. Draf (`belum`) dibuat saat siswa pertama kali menyimpan teks/berkas tanpa mengumpulkan dan tidak dihitung
    sebagai mengumpulkan. `terlambat` dihitung server dari waktu kumpul vs `tenggat` (batas tepat waktu inklusif);
    kumpul ulang revisi mempertahankan status terlambat pengumpulan sebelumnya; mengubah tenggat menghitung ulang
    `terlambat` semua jawaban dari `dikumpulkan_pada`. Pengembalian mencatat `dinilai_oleh`/`dinilai_pada`.

- **Siswa** melihat nilai hanya setelah dinilai dan umpan balik setelah dinilai/dikembalikan; tidak pernah data
  siswa lain. Tugas luring: siswa hanya melihat status dan nilai.
- **Tracking per tugas** (`tugas.tracking`): semua siswa anggota aktif dengan status belum mengumpulkan /
  dikumpulkan / terlambat / dikembalikan / dinilai, jumlah per status, filter, dan nilai cepat. **Rekap tugas**
  (tab course `tugas.rekap`, hanya baca): siswa × tugas (nilai bila dinilai, selain itu status) plus progress tugas
  per siswa (tugas terbit yang sudah dikumpulkan dan rata-rata nilai dalam persen). Ekspor Excel ditunda.
  Jumlah query tetap (tanpa N+1). Progress materi tetap di tab **Progress** milik Materi (tidak diubah).
- **Slot**: `SectionItem` (tugas tampil bersama materi, satu ruang `urutan`), `SectionActions` (tambah tugas),
  `CourseNav` (tab Rekap tugas dan Tugas terhapus), `Dashboard` (siswa: tenggat terdekat dan jawaban dikembalikan;
  guru/admin: jawaban menunggu dinilai). Prop bersama `tugasCourse` dan `tugasDashboard` (hanya di dashboard).
- **Hapus berantai**: section → tugas → lampiran tugas dan jawaban → lampiran jawaban; tugas terhapus dipulihkan dari
  tab **Tugas terhapus** (hanya bila section-nya masih ada). Satu jawaban aktif per (tugas, siswa) (`uniqueActive`);
  baris terhapus dipulihkan, bukan diduplikasi.
- **Data demo** `TugasDemoSeeder` (hanya `APP_ENV=local`): di section terakhir course demo, satu tugas berkas
  (cara kumpul `keduanya`, PDF/DOC/DOCX, boleh terlambat) dengan jawaban teks dari `siswa1.demo@mail.com`, dan satu
  tugas luring; tanpa berkas biner; dilewati bila course demo sudah punya tugas.

## Modul Kalender

Halaman **Kalender** (menu grup Akademik, permission `kalender.lihat`: guru, siswa; admin semua) berisi tenggat
tugas pada periode aktif sesi (docs/RENCANA-FITUR-2.md Tahap C). Tanpa tabel dan tanpa feed iCal.

- **Kepemilikan dan arah dependensi**: modul Kalender memiliki halaman, menu, permission, dan kontrak
  `Contracts\CalendarEventSource` (`eventsFor(User, $from, $to)`, jumlah query tetap). Modul hilir mendaftar dari
  service provider-nya, `CalendarService::register('Tugas', AssignmentCalendarEvents::class)`, sehingga arahnya
  Tugas → Kalender (pola sama dengan `SectionItemService`). Kalender tidak mengimpor Tugas, Course, atau Periode;
  setiap sumber menerapkan aturan tampil modulnya sendiri. Modul lain (mis. jadwal ujian) cukup menambah sumber.
- **Data**: `GET /kalender/kejadian?mulai=YYYY-MM-DD&sampai=YYYY-MM-DD` (JSON, dimuat FullCalendar saat tampilan
  berpindah, pola sama dengan `/notifikasi/terbaru`). Tanggal dibaca sebagai tanggal WIB, `sampai` eksklusif,
  `sampai` harus setelah `mulai`, rentang maks. 93 hari (`CalendarRangeRequest`). Per kejadian: `judul`, `course`,
  `course_id`, `warna` (indeks 0..9 dari `crc32(course_id)`, stabil), `waktu` (ISO UTC), `mulai` (jam dinding WIB
  tanpa offset), `url`, `draf`, `status`/`status_label` (siswa), `menunggu` (guru/admin).
- **Tenggat tugas** (`Tugas\Support\AssignmentCalendarEvents`): tugas bertenggat di rentang. Course yang dikelola
  (`CourseService::managedQuery`: guru pengampu, admin semua course) di periode aktif sesi: semua tugas termasuk
  draf (bertanda draf) dan section tersembunyi, plus jumlah jawaban berstatus `dikumpulkan` dari siswa anggota
  aktif (`AssignmentTrackingService::waitingCounts`, dipakai juga dashboard). Course tempat ia anggota siswa: sama
  dengan halaman tugas (terbit, section tampil dan dibuka, course terbit di periode default, `dibuka_pada`
  tercapai), dengan status jawabannya sendiri. **Tugas yang belum dibuka tidak ditampilkan** (halaman tugasnya
  404 untuk siswa; judulnya tidak dibocorkan).
- **UI** (`Pages/Index.vue`, `Components/DeadlineCalendar.vue`): FullCalendar 6 (`@fullcalendar/core`, `daygrid`,
  `list`, `interaction`, `vue3`, MIT) dimuat sebagai chunk terpisah hanya di halaman ini; locale Indonesia, minggu
  mulai Senin, `timeZone: 'Asia/Jakarta'` tanpa plugin zona waktu (server mengirim jam dinding WIB; WIB tanpa DST).
  Tampilan bulan dan agenda (bawaan di layar kecil), tombol hari ini/sebelumnya/berikutnya, legenda course
  sebagai filter, klik tanggal membuka agenda hari itu. Warna course di `Components/colors.ts` (teks gelap di latar
  terang, teks terang di mode gelap). Dashboard: tautan **Kalender** di kartu tenggat/menunggu dinilai milik Tugas.
  (Versi 7 FullCalendar menggabungkan plugin ke paket `@fullcalendar/vue3` dan butuh `temporal-polyfill`; paket
  `daygrid`/`list`/`interaction` terbaru adalah 6.1.22.)

## Notifikasi di aplikasi (core)

Saluran **database saja** (docs/RENCANA-FITUR-2.md Tahap B). Core menyediakan plumbing; kelas
notifikasi dimiliki modul pengirimnya dan core tidak mengimpor kelas modul.

- **Tabel** `notifications` (migration core, bawaan Laravel dengan `uuidMorphs('notifiable')`, id UUID):
  tabel sistem tanpa soft delete. `type` berisi **kunci jenis** (mis. `tugas.baru`), bukan nama kelas.
  Index `(notifiable_type, notifiable_id, read_at)` untuk hitungan lonceng.
- **Dasar** `App\Notifications\AppNotification`: `type()` (kunci jenis), `payload()` (`judul`, `pesan`,
  `url` path relatif, data tambahan). `via()` kosong dan `shouldSend()` false bila penerima dihapus,
  dinonaktifkan, atau mematikan jenis itu, sehingga notifikasinya **tidak dibuat sama sekali**.
  Kirim data skalar (id, judul), bukan model, agar job tidak gagal bila datanya terhapus.
- **Ringkasan**: notifikasi yang mengimplementasikan `Contracts\DigestNotification` (`digestKey()`,
  `mergeDigest()`) dikirim lewat `Channels\DigestDatabaseChannel`: paling banyak satu notifikasi belum
  dibaca per (penerima, jenis, kunci; disimpan di `data.kunci`), digabung di bawah cache lock dan
  `lockForUpdate`, `created_at` diperbarui agar naik ke atas daftar.
- **Registri jenis**: modul mendaftar dari service provider-nya,
  `NotificationService::registerType('tugas.baru', 'Tugas baru', 'keterangan', ['siswa'])`; peran dipakai
  untuk menyaring halaman pengaturan (admin melihat semua).
- **Pengaturan** (Pengaturan > Notifikasi, `settings/notifikasi`): per jenis hidup/mati, bawaan hidup.
  Disimpan di kolom JSON `users.notification_preferences` berisi hanya jenis yang dimatikan
  (`{"tugas.baru": false}`): ikut termuat bersama baris user, sehingga fan-out ke ratusan penerima tidak
  butuh query tambahan per penerima; jenis peran lain yang pernah tersimpan dipertahankan.
- **UI**: lonceng (`components/NotificationBell.vue`) di header dengan prop bersama
  `notifikasi.belum_dibaca` (satu COUNT ber-index); 10 terbaru dimuat (`GET /notifikasi/terbaru`, JSON)
  saat dropdown dibuka. Halaman `/notifikasi` (20 per halaman), tandai dibaca satu (`PATCH
  /notifikasi/{id}/baca`) atau semua (`PATCH /notifikasi/baca-semua`). Klik = `GET /notifikasi/{id}/buka`:
  tandai dibaca lalu redirect ke `url` hanya bila berupa path relatif aplikasi (bukan `//host` atau URL
  absolut). Notifikasi dicari lewat relasi milik pengguna yang login: milik orang lain = 404. Halaman tujuan
  tetap memeriksa otorisasinya sendiri (mis. siswa yang sudah dikeluarkan mendapat 404).
- **Antrean dan scheduler**: container `queue` (`queue:work`) dan `scheduler` (`schedule:work`) di
  `compose.yaml`. Modul mendaftarkan jadwalnya sendiri lewat
  `$this->callAfterResolving(Schedule::class, fn (Schedule $s) => $s->command(...)->hourly()->withoutOverlapping())`.
  Fan-out (satu notifikasi ke semua siswa course) selalu di job antrean, per 200 penerima, bukan di request.

### Notifikasi modul Materi dan Tugas

| Jenis                 | Penerima                                                | Kapan                                                                   |
| --------------------- | ------------------------------------------------------- | ----------------------------------------------------------------------- |
| `materi.baru`         | siswa anggota aktif                                     | materi pertama kali terlihat siswa                                      |
| `tugas.baru`          | siswa anggota aktif                                     | tugas pertama kali terlihat siswa                                       |
| `tugas.nilai`         | siswa yang dinilai                                      | guru menilai (juga menilai ulang); nilai tidak ditulis di notifikasi    |
| `tugas.dikembalikan`  | siswa yang jawabannya dikembalikan                      | guru mengembalikan untuk revisi                                         |
| `tugas.jawaban_masuk` | guru anggota aktif course                               | siswa mengumpulkan; ringkasan per tugas (jumlah + waktu terakhir)       |
| `tugas.pengingat`     | siswa yang belum mengumpulkan (belum/draf/dikembalikan) | 24 jam dan 3 jam sebelum tenggat, tugas daring bertenggat yang terlihat |

- **"Terlihat siswa"** dihitung tanpa sesi: item terbit (tugas: juga `dibuka_pada` tercapai), section
  tampil dan `tampil_mulai` tercapai, course terbit di tahun ajaran **default** (`CourseService::isOpenToSiswa()`,
  `openSectionsQuery()`; penerima `activeSiswaQuery()`/`activeGuruQuery()`: anggota aktif, akun aktif dan
  belum dihapus).
- **Sekali saja**: `materials.diumumkan_pada` / `assignments.diumumkan_pada` diisi atomik
  (`UPDATE … WHERE diumumkan_pada IS NULL`) di transaksi yang sama dengan pembuatan notifikasi; terbit
  ulang tidak mengumumkan lagi. Terbit/buat-terbit/ubah mengantrekan job `AnnounceMaterial`/`AnnounceAssignment`
  (setelah commit). Bila item belum terlihat (section tersembunyi, jadwal di masa depan, course draft/periode
  lain), pemindai tiap jam (`materi:umumkan`, `tugas:umumkan`) mengumumkannya **setelah terlihat** (jeda
  paling lama ±1 jam). Migration mengisi `diumumkan_pada` untuk item yang sudah terbit agar tidak ada banjir
  notifikasi lama saat fitur dipasang (akibatnya item lama yang terbit tetapi belum terlihat tidak diumumkan).
  Siswa yang bergabung belakangan tidak mendapat notifikasi item lama.
- **Nilai keluar/dikembalikan** hanya dikirim bila tugasnya terlihat oleh siswa itu (tugas di section
  tersembunyi atau draf tidak membocorkan judulnya).
- **Pengingat**: `tugas:pengingat-tenggat` tiap jam mengantrekan `SendDeadlineReminders` untuk tugas yang
  tenggatnya dalam 24 jam. Sisa > 3 jam: pengingat `24j` (jadi dikirim antara 24 dan 23 jam sebelum tenggat,
  atau lebih lambat bila scheduler sempat mati); sisa ≤ 3 jam: hanya `3j` (24j yang terlewat tidak dikirim
  lagi); setelah tenggat tidak pernah. Tabel `assignment_reminders` (tabel teknis, tanpa soft delete) dengan
  index unik `(assignment_id, siswa_id, jenis)` + `insertOrIgnore` menjamin sekali per siswa per jenis walau
  scheduler/worker tumpang tindih; tenggat yang diubah tidak memicu pengingat ulang. Teks memakai WIB
  (Asia/Jakarta); waktu disimpan UTC.
