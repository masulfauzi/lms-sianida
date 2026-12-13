import {
    BookOpen,
    Box,
    CalendarClock,
    CalendarDays,
    ClipboardList,
    FileText,
    GraduationCap,
    LayoutGrid,
    School,
    Settings,
    ShieldCheck,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';

/**
 * Nama ikon yang boleh dipakai di module.json ("icon": "users").
 * Daftar sengaja eksplisit agar bundle tidak memuat semua ikon lucide;
 * tambahkan di sini bila modul membutuhkan ikon baru.
 */
const icons: Record<string, LucideIcon> = {
    'book-open': BookOpen,
    box: Box,
    'calendar-clock': CalendarClock,
    'calendar-days': CalendarDays,
    'clipboard-list': ClipboardList,
    'file-text': FileText,
    'graduation-cap': GraduationCap,
    'layout-grid': LayoutGrid,
    school: School,
    settings: Settings,
    'shield-check': ShieldCheck,
    users: Users,
};

export function moduleIcon(name: string | undefined): LucideIcon {
    return (name && icons[name]) || Box;
}
