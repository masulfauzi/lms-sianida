// Notifikasi di aplikasi (lonceng, halaman daftar, pengaturan). Bentuk dari NotificationService::toClient().
export type NotificationItem = {
    id: string;
    jenis: string;
    label: string;
    judul: string;
    pesan: string;
    ada_tautan: boolean;
    dibaca: boolean;
    waktu: string | null;
};

export type NotificationSummary = {
    belum_dibaca: number;
};

export type NotificationPreference = {
    jenis: string;
    label: string;
    keterangan: string;
    aktif: boolean;
};
