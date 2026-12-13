/** Status pratinjau PDF (Tahap E). PDF asli selalu `siap`. */
export type AttachmentPreviewState = {
    status: 'menunggu' | 'siap' | 'gagal';
    /** Alasan singkat bila gagal. */
    pesan: string | null;
    /** PDF untuk penampil (route terotorisasi) bila siap. */
    url: string | null;
    /** Endpoint JSON untuk polling ringan saat menunggu. */
    status_url: string;
};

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
    /** Null bila tidak ada pratinjau PDF (gambar, berkas lain). */
    pratinjau: AttachmentPreviewState | null;
};

/** Batas unggah global (config/lampiran.php). */
export type LampiranConfig = {
    ekstensi: string[];
    maks_kb: number;
    maks_per_unggah: number;
};
