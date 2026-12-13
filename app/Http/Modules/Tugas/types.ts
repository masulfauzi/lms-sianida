import type { AttachmentItem } from '@/types';

export type CaraKumpul = 'file' | 'teks' | 'keduanya' | 'luring';

export type CaraOption = { value: CaraKumpul; label: string };

/** Status jawaban di database. */
export type SubmissionStatus =
    | 'belum'
    | 'dikumpulkan'
    | 'dikembalikan'
    | 'dinilai';

/** Kelompok tracking (terlambat = dikumpulkan melewati tenggat). */
export type TrackingStatus =
    | 'belum'
    | 'dikumpulkan'
    | 'terlambat'
    | 'dikembalikan'
    | 'dinilai';

export type AssignmentDetail = {
    id: string;
    section_id: string;
    judul: string;
    /** HTML yang sudah disanitasi server. */
    instruksi: string | null;
    cara_kumpul: CaraKumpul;
    cara_kumpul_label: string;
    dibuka_pada: string | null;
    tenggat: string | null;
    boleh_terlambat: boolean;
    batas_terlambat: string | null;
    /** Batas akhir siswa mengubah jawaban (tenggat atau batas terlambat); null = tanpa batas. */
    ditutup_pada: string | null;
    nilai_maks: number;
    jenis_file: string[] | null;
    maks_file: number | null;
    /** Ekstensi berkas jawaban yang diterima (jenis_file ∩ global). */
    ekstensi: string[];
    maks_berkas: number;
    terbit: boolean;
    lampiran: AttachmentItem[];
};

export type SubmissionDetail = {
    id: string;
    status: SubmissionStatus;
    status_label: string;
    tracking: TrackingStatus;
    jawaban_teks: string | null;
    dikumpulkan_pada: string | null;
    terlambat: boolean;
    /** Desimal sebagai string ("87.50"); null sebelum dinilai. */
    nilai: string | null;
    umpan_balik: string | null;
    dinilai_pada: string | null;
    /** Hanya untuk guru/admin. */
    dinilai_oleh?: string | null;
    lampiran: AttachmentItem[];
};

/** Item tugas di halaman course (AssignmentSectionItems di server). */
export type AssignmentSectionItem = {
    modul: 'Tugas';
    id: string;
    section_id: string;
    urutan: number;
    judul: string;
    cara_kumpul: CaraKumpul;
    cara_kumpul_label: string;
    dibuka_pada: string | null;
    tenggat: string | null;
    terbit: boolean;
    /** Siswa: status jawabannya sendiri; null untuk guru/admin. */
    status: TrackingStatus | null;
    nilai: string | null;
    nilai_maks: number;
    kelola: boolean;
};

/** Prop bersama `tugasCourse` di halaman yang punya parameter {course}. */
export type TugasCourseProp = {
    kelola: boolean;
    nilai: boolean;
};

/** Prop bersama `tugasDashboard` (hanya di dashboard). */
export type TugasDashboardProp = {
    tenggat:
        | {
              id: string;
              judul: string;
              course: string;
              tenggat: string | null;
              terlambat: boolean;
              revisi: boolean;
          }[]
        | null;
    menunggu: {
        total: number;
        items: {
            id: string;
            judul: string;
            course: string;
            menunggu: number;
        }[];
    } | null;
};

export type TrackingRow = {
    user_id: string;
    name: string;
    email: string;
    status: TrackingStatus;
    dikumpulkan_pada: string | null;
    terlambat: boolean;
    nilai: string | null;
    umpan_balik: string | null;
    dinilai_pada: string | null;
    ada_jawaban: boolean;
};

export type TrackingCounts = { siswa: number } & Record<TrackingStatus, number>;

export type RecapAssignment = {
    id: string;
    judul: string;
    section: string;
    terbit: boolean;
    nilai_maks: number;
    tenggat: string | null;
};

export type RecapRow = {
    user_id: string;
    name: string;
    email: string;
    cells: Record<string, { status: TrackingStatus; nilai: string | null }>;
    /** Tugas terbit yang sudah dikumpulkan/dinilai/dikembalikan. */
    selesai: number;
    /** Rata-rata nilai tugas terbit yang dinilai, dalam persen nilai maksimum. */
    rata_rata: number | null;
};
