/** Satu kejadian dari GET /kalender/kejadian (CalendarService::eventsFor). */
export type CalendarItem = {
    id: string;
    jenis: string;
    judul: string;
    /** ISO 8601 (UTC). */
    waktu: string;
    /** Jam dinding WIB tanpa offset ("2026-12-10T17:00:00"), untuk FullCalendar. */
    mulai: string;
    url: string;
    course_id: string;
    course: string;
    /** Indeks warna course 0..9 (Components/colors.ts). */
    warna: number;
    draf: boolean;
    /** Status milik pengguna sendiri (siswa), mis. belum/dikumpulkan/terlambat/dinilai/dikembalikan. */
    status: string | null;
    status_label: string | null;
    /** Jumlah menunggu tindakan pengguna (guru/admin: jawaban belum dinilai). */
    menunggu: number | null;
};

export type CalendarCourse = { id: string; nama: string; warna: number };

export type CalendarResponse = {
    events: CalendarItem[];
    courses: CalendarCourse[];
};
