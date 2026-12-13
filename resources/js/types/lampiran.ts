/** Lampiran untuk ditampilkan (Attachment::toClient() di server). */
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

/** Batas unggah global (config/lampiran.php). */
export type LampiranConfig = {
    ekstensi: string[];
    maks_kb: number;
    maks_per_unggah: number;
};
