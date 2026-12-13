export type PeriodeSummary = {
    /** UUID v7. */
    id: string;
    nama: string;
    is_default: boolean;
};

/** Prop bersama `periode` (lihat Services/PeriodeAktif::sharedProps). Null untuk tamu. */
export type PeriodeProp = {
    /** Periode yang sedang dipakai; null bila belum ada tahun ajaran default. */
    active: PeriodeSummary | null;
    is_default: boolean;
    /** Hanya untuk tampilan; server tetap memeriksa permission periode.pindah. */
    can_switch: boolean;
    can_manage: boolean;
    /** Kosong bila tidak boleh berpindah periode. */
    options: PeriodeSummary[];
};

export type TahunAjaranRow = {
    id: string;
    nama: string;
    /** YYYY-MM-DD */
    mulai: string;
    selesai: string;
    is_default: boolean;
    deleted_at: string | null;
    can: {
        update: boolean;
        setDefault: boolean;
        delete: boolean;
        restore: boolean;
    };
};

export type EditableTahunAjaran = {
    id: string;
    nama: string;
    mulai: string;
    selesai: string;
    is_default: boolean;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    from: number | null;
    to: number | null;
    total: number;
};
