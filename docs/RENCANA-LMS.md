# Rencana LMS Skanida

Dokumen keputusan desain yang disetujui pemilik proyek. Ini acuan implementasi
tahap 1–5. Bila kode dan dokumen ini berbeda, perbarui salah satunya secara
sadar, jangan dibiarkan.

## Aturan umum tabel

- **Primary key UUID** (UUID v7, trait `HasUuids` Laravel) untuk tabel `users`
  dan semua tabel domain. Semua foreign key ke tabel tersebut juga UUID.
- **Soft delete** (`deleted_at`) untuk `users` dan semua tabel domain.
- **Dikecualikan** dari UUID dan soft delete: tabel sistem bawaan
  (`migrations`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`,
  `sessions`, `password_reset_tokens`) serta tabel Spatie (`roles`,
  `permissions`, `role_has_permissions`). Kolom yang merujuk ke user
  (`sessions.user_id`, `model_has_roles.model_id`, `passkeys.user_id`, dst.)
  tetap ikut bertipe UUID.
- **Cascade soft delete**: menghapus induk men-soft-delete turunannya dalam
  satu transaksi dengan timestamp yang sama; memulihkan induk memulihkan
  turunan yang terhapus bersamanya (bukan yang sudah terhapus lebih dulu).
  Foreign key memakai `restrictOnDelete` sehingga hapus permanen induk yang
  masih punya turunan ditolak.
- **Unik hanya untuk data aktif**: kolom bantu generated
  `CASE WHEN deleted_at IS NULL THEN 1 ELSE NULL END` ikut di index unik,
  sehingga data yang sudah di-soft-delete tidak memblokir nilai yang sama.
  Bila data yang sama dimasukkan lagi (mis. siswa ke course yang sama), baris
  lama dipulihkan, bukan dibuat baris baru.
- **File** tetap di disk saat soft delete; baru dihapus saat hapus permanen.
  Belum ada pembersihan otomatis (prune).

## Periode (tahun ajaran)

Tabel `tahun_ajaran`: `id`, `nama` (mis. "2026/2027", unik), `mulai`,
`selesai`, `is_default` (hanya satu yang default), timestamps, `deleted_at`.

- Admin mengelola tahun ajaran dan menentukan default.
- **Periode aktif per sesi**: guru dan admin dapat berpindah ke tahun ajaran
  mana pun (termasuk yang sudah lewat) lewat menu di dashboard. Pilihan
  disimpan di sesi, hanya berlaku untuk sesi itu, dan kembali ke default
  setelah logout. Siswa selalu memakai default dan tidak bisa berpindah.
- Satu service menentukan periode aktif (pilihan sesi bila valid, selain itu
  default). Bila periode di sesi sudah dihapus, kembali ke default.
- UI selalu menampilkan periode yang sedang dipakai dan menandai bila bukan
  default.
- Tidak ada tabel semester.

## Course

`courses`: `id`, `tahun_ajaran_id`, `nama`, `kode`, `deskripsi`, `cover`,
`dibuat_oleh`, `status` (draft/terbit/arsip), `kode_gabung` (unik),
`gabung_aktif`, `disalin_dari` (UUID course asal salinan, nullable; Tahap D), timestamps, `deleted_at`.

`course_members`: `id`, `course_id`, `user_id`, `peran` (guru/siswa),
`cara_masuk` (kode/ditambahkan), `ditambahkan_oleh`, `bergabung_pada`,
timestamps, `deleted_at`. Unik (course, user) untuk data aktif.

`course_sections`: `id`, `course_id`, `judul`, `deskripsi`, `urutan`, `tampil`,
`tampil_mulai`, timestamps, `deleted_at`.

- Guru membuat course baru pada periode aktif sesinya dan otomatis menjadi
  anggota guru. Course boleh punya lebih dari satu guru.
- **Tampil**: siswa melihat course bila ia anggota, tahun ajarannya sama
  dengan periode aktif, dan status terbit. Guru melihat course yang ia ajar
  pada periode aktif sesinya, termasuk draft. Admin melihat semua course pada
  periode aktif sesinya.
- **Periode lama**: guru boleh mengubah apa pun (isi, tugas, nilai) pada course
  di periode yang sudah lewat.
- **Masuk course**, dua cara:
    1. Siswa memasukkan kode gabung; hanya untuk course terbit di periode
       default dengan `gabung_aktif`. Percobaan dibatasi (rate limit). Guru bisa
       membuat ulang kode atau mematikan gabung mandiri.
    2. Guru (course tersebut) atau admin menambahkan akun berperan siswa.
- Guru/admin dapat mengeluarkan anggota (soft delete).

## Materi

`materials`: `id`, `section_id`, `judul`, `jenis` (teks/file/tautan/video),
`isi`, `url`, `urutan`, `terbit`, `dibuat_oleh`, timestamps, `deleted_at`.

`attachments` (dipakai materi, tugas, dan jawaban siswa; polimorfik UUID):
`id`, `attachable_type`, `attachable_id`, `disk`, `path`, `nama_asli`, `mime`,
`ukuran`, `diunggah_oleh`, timestamps, `deleted_at`.

`material_views`: `id`, `material_id`, `user_id`, `pertama_dibuka`,
`terakhir_dibuka`, `selesai_pada`, timestamps, `deleted_at`.

- File disimpan di disk privat (bukan `public/`) dan hanya bisa diunduh
  anggota course (atau admin) lewat route yang diotorisasi.
- Jenis dan ukuran file dibatasi (PDF, PPT/PPTX, DOC/DOCX, XLS/XLSX, gambar,
  dsb.).
- Isi teks berformat wajib disanitasi di server (cegah XSS).
- Materi dan tugas dalam satu section diurutkan bersama lewat `urutan`.

## Tugas dan penilaian

`assignments`: `id`, `section_id`, `judul`, `instruksi`, `cara_kumpul`
(file/teks/keduanya/luring), `dibuka_pada`, `tenggat`, `boleh_terlambat`,
`batas_terlambat`, `nilai_maks` (default 100), `jenis_file`, `maks_file`,
`urutan`, `terbit`, `dibuat_oleh`, timestamps, `deleted_at`.

`submissions` (satu baris per siswa per tugas, unik untuk data aktif): `id`,
`assignment_id`, `siswa_id`, `status` (belum/dikumpulkan/dikembalikan/dinilai),
`jawaban_teks`, `dikumpulkan_pada`, `pertama_dikumpulkan_pada` (Tahap A
`docs/RENCANA-FITUR-2.md`; dasar `terlambat`), `terlambat`, `nilai`,
`umpan_balik`, `dinilai_oleh`, `dinilai_pada`, timestamps, `deleted_at`.

- Guru dapat menilai tanpa unggahan (tugas luring).
- Nilai antara 0 dan `nilai_maks`.

## Tracking

- Per tugas: semua siswa anggota course dibandingkan dengan `submissions`,
  dikelompokkan belum mengumpulkan / sudah / terlambat / sudah dinilai,
  beserta jumlahnya.
- Per materi: siapa yang sudah dan belum membuka (`material_views`).
- Progress per siswa per course.

## Tahapan

Status: tahap 1–5 **selesai** (cabang `feat/lms-core`). Rincian implementasi per modul ada di
`docs/ARSITEKTUR-MODUL.md`.

1. ✅ Konversi UUID + soft delete untuk `users`, fondasi bersama (UUID, soft
   delete, cascade, unik-aktif, stub `make:module`).
2. ✅ Modul Periode + pemilih periode di dashboard.
3. ✅ Modul Course: anggota, kode gabung, section.
4. ✅ Modul Materi + attachments + tracking materi.
5. ✅ Modul Tugas: pengumpulan, penilaian, tracking.

Catatan penyesuaian terhadap rencana:

- `deleted_at` berpresisi mikrodetik (`TIMESTAMP(6)`) agar pemulihan berantai bisa membedakan turunan yang
  dihapus pada detik yang sama dengan induknya.
- Tabel `attachments` dan layanan unduhnya ada di core (bukan di modul Materi) karena dipakai materi, tugas, dan
  jawaban; `attachable_type` berisi alias pendek (`materi`, `tugas`, `jawaban`), bukan nama kelas. Komponen
  frontend bersama (editor teks berformat, daftar lampiran) juga dipindah ke core pada tahap 5.
- Tracking tugas memakai lima kelompok: belum mengumpulkan, dikumpulkan, terlambat, dikembalikan, dinilai
  (dikembalikan dipisah agar terlihat jawaban yang menunggu revisi siswa). Draf siswa (`status` belum) tetap
  dihitung belum mengumpulkan.
- `nilai_maks` bilangan bulat 1..1000; `nilai` boleh desimal dua angka (mis. 87,5).
- Progress per siswa per course ditampilkan di dua tab yang dimiliki modulnya masing-masing: **Progress** (materi
  selesai, modul Materi) dan **Rekap tugas** (siswa × tugas, jumlah tugas dikumpulkan, rata-rata nilai, modul
  Tugas), sehingga Materi dan Tugas tetap tidak saling bergantung.

Ditunda (sebagian dilanjutkan di `docs/RENCANA-FITUR-2.md`): salin course, rekap nilai Excel, impor siswa, pengumuman, pengingat
tenggat, kuis, rubrik, forum, presensi.
