/**
 * Warna course (indeks dari CalendarService::colorOf, stabil per course id). Teks gelap di latar
 * terang dan teks terang di latar gelap (mode gelap) menjaga kontras; garis kiri memberi aksen warna.
 * Kelas ditulis lengkap agar terdeteksi Tailwind.
 */
const palette: { chip: string; dot: string }[] = [
    {
        chip: 'border-l-sky-500 bg-sky-50 text-sky-950 dark:bg-sky-950 dark:text-sky-50',
        dot: 'bg-sky-500',
    },
    {
        chip: 'border-l-emerald-500 bg-emerald-50 text-emerald-950 dark:bg-emerald-950 dark:text-emerald-50',
        dot: 'bg-emerald-500',
    },
    {
        chip: 'border-l-amber-500 bg-amber-50 text-amber-950 dark:bg-amber-950 dark:text-amber-50',
        dot: 'bg-amber-500',
    },
    {
        chip: 'border-l-rose-500 bg-rose-50 text-rose-950 dark:bg-rose-950 dark:text-rose-50',
        dot: 'bg-rose-500',
    },
    {
        chip: 'border-l-violet-500 bg-violet-50 text-violet-950 dark:bg-violet-950 dark:text-violet-50',
        dot: 'bg-violet-500',
    },
    {
        chip: 'border-l-teal-500 bg-teal-50 text-teal-950 dark:bg-teal-950 dark:text-teal-50',
        dot: 'bg-teal-500',
    },
    {
        chip: 'border-l-orange-500 bg-orange-50 text-orange-950 dark:bg-orange-950 dark:text-orange-50',
        dot: 'bg-orange-500',
    },
    {
        chip: 'border-l-indigo-500 bg-indigo-50 text-indigo-950 dark:bg-indigo-950 dark:text-indigo-50',
        dot: 'bg-indigo-500',
    },
    {
        chip: 'border-l-lime-600 bg-lime-50 text-lime-950 dark:bg-lime-950 dark:text-lime-50',
        dot: 'bg-lime-600',
    },
    {
        chip: 'border-l-fuchsia-500 bg-fuchsia-50 text-fuchsia-950 dark:bg-fuchsia-950 dark:text-fuchsia-50',
        dot: 'bg-fuchsia-500',
    },
];

export function courseColor(index: number): { chip: string; dot: string } {
    return palette[
        ((index % palette.length) + palette.length) % palette.length
    ];
}
