export type CourseStatus = 'draft' | 'terbit' | 'arsip';

export type StatusOption = { value: CourseStatus; label: string };

export type CourseCard = {
    /** UUID v7. */
    id: string;
    nama: string;
    kode: string | null;
    deskripsi: string | null;
    status: CourseStatus;
    status_label: string;
    guru: string[];
    siswa_count: number;
    /** Peran pengguna ini di course (null untuk admin yang bukan anggota). */
    peran_saya: 'guru' | 'siswa' | null;
    deleted_at: string | null;
};

export type CourseSummary = {
    id: string;
    nama: string;
    kode: string | null;
    deskripsi: string | null;
    status: CourseStatus;
    status_label: string;
};

/** Hanya untuk tampilan; server tetap memeriksa CoursePolicy. */
export type CourseAbilities = {
    update: boolean;
    manageMembers: boolean;
    manageSections: boolean;
    delete: boolean;
    /** Salin ke tahun ajaran lain (course.salin); hanya dikirim halaman milik Course. */
    copy?: boolean;
};

/** Pilihan tahun ajaran tujuan "Salin course". */
export type CopyTargetOption = {
    id: string;
    nama: string;
    /** Tahun ajaran course ini sendiri. */
    is_current: boolean;
    /** Pergeseran tanggal (hari kalender; negatif = mundur). */
    geser_hari: number;
};

/** Prop `salin` halaman pengaturan (null bila tidak boleh menyalin). */
export type CopyForm = {
    tahun_ajaran: string | null;
    options: CopyTargetOption[];
    assignGuru: boolean;
    gurus: UserOption[];
    /** Salinan oleh pengguna ini masih diproses. */
    pending: boolean;
};

/** Asal salinan (hanya untuk pengelola course). */
export type CopiedFrom = { nama: string; tahun_ajaran: string | null };

export type SectionRow = {
    id: string;
    judul: string;
    deskripsi: string | null;
    urutan: number;
    tampil: boolean;
    /** ISO 8601 atau null (langsung terbuka). */
    tampil_mulai: string | null;
    terlihat_siswa: boolean;
    /** Isi section dari modul hilir, sudah diurutkan bersama (urutan). */
    items: SectionItem[];
};

/**
 * Item section dari modul hilir (SectionItemSource di server). `modul` menentukan slot
 * `app/Http/Modules/{modul}/Slots/SectionItem.vue` yang merendernya; kunci lain milik modul itu.
 */
export type SectionItem = {
    modul: string;
    id: string;
    section_id: string;
    urutan: number;
    [key: string]: unknown;
};

export type MemberRow = {
    id: string;
    user_id: string;
    name: string;
    email: string;
    aktif: boolean;
    peran: 'guru' | 'siswa';
    cara_masuk: 'kode' | 'ditambahkan';
    cara_masuk_label: string;
    ditambahkan_oleh: string | null;
    bergabung_pada: string;
    is_self: boolean;
};

export type UserOption = { id: string; name: string; email: string };

/** Prop bersama `courseSaya` (hanya di dashboard). */
export type CourseSayaProp = {
    semua: boolean;
    items: CourseCard[];
};

export type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
};
