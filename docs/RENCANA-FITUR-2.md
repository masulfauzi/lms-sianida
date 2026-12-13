# Rencana Fitur Lanjutan LMS Skanida

Keputusan pemilik proyek (Desember 2026). Melengkapi `docs/RENCANA-LMS.md`;
aturan umum tabel di sana (UUID, soft delete, unik-aktif, cascade) tetap
berlaku untuk tabel domain baru.

## Tahap A — Perbaikan status terlambat + ekspor Excel

**Terlambat**

- Kolom baru `submissions.pertama_dikumpulkan_pada`, diisi saat jawaban
  pertama kali dikumpulkan dan tidak berubah oleh revisi.
- `terlambat` dihitung dari `pertama_dikumpulkan_pada` dibandingkan tenggat.
- Revisi setelah dikembalikan guru tidak membuat jawaban terlambat.
- Mengubah tenggat menghitung ulang `terlambat` dari
  `pertama_dikumpulkan_pada` (tenggat diperpanjang menghapus tanda terlambat).
- Migration baru (bukan edit migration lama) dengan backfill dari data yang ada.

**Ekspor Excel**

- `maatwebsite/excel` (versi 4, mendukung Laravel 13).
- Tombol "Unduh Excel" di halaman Rekap tugas; hanya guru course dan admin.
- Kepala: course, tahun ajaran, guru, tanggal ekspor.
- Sheet "Nilai": no, nama, email, nilai per tugas, rata-rata.
- Sheet "Status": status per tugas (belum/dikumpulkan/terlambat/dikembalikan/dinilai).
- Cegah formula injection (nilai sel yang diawali `= + - @` dinetralkan).

## Tahap B — Notifikasi dan pengingat (di aplikasi saja)

- Infrastruktur: container queue worker dan scheduler di `compose.yaml`
  (dev); tabel `notifications` bawaan Laravel dengan `notifiable` UUID,
  diperlakukan sebagai tabel sistem (tanpa soft delete).
- Saluran: **database (di aplikasi) saja**. Email dan WhatsApp belum.
- UI: lonceng di header dengan jumlah belum dibaca, halaman daftar, tandai
  dibaca (satu/semua).
- Siswa diberi tahu: tugas baru terbit, materi baru terbit, nilai keluar,
  tugas dikembalikan.
- Guru diberi tahu: jawaban masuk, dalam bentuk ringkasan (tidak satu
  notifikasi per jawaban).
- Pengingat tenggat: scheduler tiap jam; kirim ke siswa yang belum
  mengumpulkan **24 jam** dan **3 jam** sebelum tenggat; tiap pengingat hanya
  sekali; hanya tugas yang benar-benar terlihat oleh siswa itu.
- Pengaturan: pengguna dapat mematikan jenis notifikasi tertentu.
- Modul pengirim notifikasi tetap mengikuti arah ketergantungan antarmodul.
- Rincian implementasi dan keputusan (pengumuman sekali via `diumumkan_pada`, pemindai tiap jam untuk
  item yang baru terlihat, aturan pengingat yang terlewat, penyimpanan pengaturan): lihat
  `docs/ARSITEKTUR-MODUL.md`, bagian "Notifikasi di aplikasi".

## Tahap C — Kalender tenggat

- Halaman Kalender: tampilan bulan + agenda; semua tugas dari course yang
  terlihat pengguna pada periode aktif sesinya; warna per course.
- Siswa: tanda sudah/belum mengumpulkan; klik membuka tugas.
- Guru: jumlah jawaban yang belum dinilai per tugas.
- FullCalendar (paket standar berlisensi MIT), dimuat hanya di halaman ini.
- Tanpa feed iCal.

## Tahap D — Salin course

- Tombol "Salin ke tahun ajaran…" untuk guru course dan admin; pilih tahun
  ajaran tujuan (boleh mana saja) dan nama baru.
- Disalin: section, materi, tugas, beserta lampirannya (file disalin fisik).
- Tidak disalin: anggota siswa, jawaban, nilai, catatan baca.
- **Guru**: hanya guru yang menyalin yang menjadi guru course baru (guru
  pendamping tidak ikut). Bila admin yang menyalin, admin memilih guru.
- Course baru berstatus draft dengan kode gabung baru; tugas hasil salinan
  berstatus draft.
- **Tanggal tugas digeser otomatis** sebesar selisih `mulai` tahun ajaran
  tujuan dan asal.
- Kolom `courses.disalin_dari` (UUID, nullable) mencatat asal salinan.
- Diproses di antrean; pengguna mendapat notifikasi saat selesai atau gagal.
  Gagal di tengah: tidak ada course setengah jadi dan berkas yang sempat
  disalin dibersihkan.

## Tahap E — Pratinjau PPT dan Word

- Container Gotenberg (LibreOffice) di jaringan internal `dev-net`, tanpa
  port ke host.
- Dikonversi ke PDF lewat antrean setelah unggah: doc, docx, ppt, pptx, xls,
  xlsx, odt, odp, ods.
- Hasil disimpan sebagai pratinjau lampiran dengan status
  menunggu/siap/gagal; hak akses sama dengan berkas asli; berkas pratinjau
  mengikuti siklus hidup lampiran (soft delete/hapus permanen).
- Penampil memakai pdf.js agar konsisten di ponsel; tombol unduh berkas asli
  tetap ada.
- Perintah artisan untuk membuat pratinjau berkas lama.

## Rilis

Setiap tahap diuji ulang, di-commit atas nama pemilik, lalu langsung di-push
ke `main`.
