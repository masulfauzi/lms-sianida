import type { TrackingStatus } from '@modules/Tugas/types';

export const trackingLabel: Record<TrackingStatus, string> = {
    belum: 'Belum mengumpulkan',
    dikumpulkan: 'Dikumpulkan',
    terlambat: 'Terlambat',
    dikembalikan: 'Dikembalikan',
    dinilai: 'Dinilai',
};

export function trackingVariant(
    status: TrackingStatus,
): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (status) {
        case 'dinilai':
            return 'default';
        case 'dikumpulkan':
            return 'secondary';
        case 'terlambat':
            return 'destructive';
        default:
            return 'outline';
    }
}

/** "87.50" -> "87,5"; null -> "—". */
export function formatNilai(nilai: string | null): string {
    if (nilai === null) {
        return '—';
    }

    return Number(nilai).toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

/** ISO (UTC) -> "YYYY-MM-DDTHH:mm" waktu lokal untuk input datetime-local. */
export function toLocalInput(value: string | null): string {
    if (!value) {
        return '';
    }

    const date = new Date(value);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** Nilai input datetime-local (waktu lokal) -> ISO UTC, atau null bila kosong. */
export function fromLocalInput(value: string): string | null {
    return value ? new Date(value).toISOString() : null;
}
