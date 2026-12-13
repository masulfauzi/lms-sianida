export type MaterialType = 'teks' | 'file' | 'tautan' | 'video';

export type JenisOption = { value: MaterialType; label: string };

export type AttachmentItem = {
    id: string;
    nama_asli: string;
    mime: string;
    ukuran: number;
    /** PDF dan gambar dibuka di browser; lainnya diunduh. */
    inline: boolean;
    /** Route unduh terotorisasi (bukan path penyimpanan). */
    url: string;
};

export type MaterialDetail = {
    id: string;
    section_id: string;
    judul: string;
    jenis: MaterialType;
    jenis_label: string;
    /** HTML yang sudah disanitasi server. */
    isi: string | null;
    url: string | null;
    /** URL embed YouTube (nocookie) / Vimeo (dnt) untuk materi video. */
    embed_url: string | null;
    terbit: boolean;
    updated_at: string | null;
    lampiran: AttachmentItem[];
};

/** Item materi di halaman course (MaterialSectionItems di server). */
export type MaterialSectionItem = {
    modul: 'Materi';
    id: string;
    section_id: string;
    urutan: number;
    judul: string;
    jenis: MaterialType;
    jenis_label: string;
    terbit: boolean;
    lampiran_count: number;
    /** Siswa: null = belum dibuka, false = dibuka, true = selesai. */
    selesai: boolean | null;
    kelola: boolean;
};

/** Prop bersama `materiCourse` di halaman yang punya parameter {course}. */
export type MateriCourseProp = {
    kelola: boolean;
    tracking: boolean;
};

export type LampiranConfig = {
    ekstensi: string[];
    maks_kb: number;
    maks_per_unggah: number;
};

export type TrackingRow = {
    user_id: string;
    name: string;
    email: string;
    status: 'belum' | 'dibuka' | 'selesai';
    pertama_dibuka: string | null;
    terakhir_dibuka: string | null;
    selesai_pada: string | null;
};

export type ProgressRow = {
    user_id: string;
    name: string;
    email: string;
    dibuka: number;
    selesai: number;
    persen: number;
};
