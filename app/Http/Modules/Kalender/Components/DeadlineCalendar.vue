<script setup lang="ts">
import type {
    CalendarApi,
    DatesSetArg,
    EventClickArg,
    EventContentArg,
    EventInput,
    EventSourceFuncArg,
} from '@fullcalendar/core';
import idLocale from '@fullcalendar/core/locales/id';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';
import type { DateClickArg } from '@fullcalendar/interaction';
import listPlugin from '@fullcalendar/list';
import FullCalendar from '@fullcalendar/vue3';
import { router } from '@inertiajs/vue3';
import {
    Award,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    CircleCheck,
    CircleDashed,
    ClipboardCheck,
    List,
    RotateCcw,
    TriangleAlert,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed, ref, shallowRef } from 'vue';
import CalendarController from '@/actions/App/Http/Modules/Kalender/Controllers/CalendarController';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { courseColor } from '@modules/Kalender/Components/colors';
import type {
    CalendarCourse,
    CalendarItem,
    CalendarResponse,
} from '@modules/Kalender/types';

const props = defineProps<{ zonaWaktu: string }>();

type ViewType = 'dayGridMonth' | 'listMonth' | 'listDay';

const calendar = ref<InstanceType<typeof FullCalendar> | null>(null);
const title = ref('');
const view = ref<ViewType>('dayGridMonth');
const loading = ref(false);
const failed = ref(false);
const courses = ref<Record<string, CalendarCourse>>({});
const hidden = ref<Set<string>>(new Set());

// Rentang terakhir yang dimuat: mengubah filter course memakai data ini (tanpa request ulang).
const cache = shallowRef<{ key: string; events: CalendarItem[] } | null>(null);

const legend = computed(() =>
    Object.values(courses.value).sort((a, b) => a.nama.localeCompare(b.nama)),
);

const small =
    typeof window !== 'undefined' &&
    window.matchMedia('(max-width: 767px)').matches;

const timeFormat = new Intl.DateTimeFormat('id-ID', {
    timeZone: props.zonaWaktu,
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
});
const dateTimeFormat = new Intl.DateTimeFormat('id-ID', {
    timeZone: props.zonaWaktu,
    dateStyle: 'full',
    timeStyle: 'short',
});

/** Jam dinding WIB sekarang tanpa offset (FullCalendar memakai timeZone bernama tanpa plugin). */
function nowInZone(): string {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-CA', {
            timeZone: props.zonaWaktu,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(new Date())
            .map((p) => [p.type, p.value]),
    );

    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}`;
}

/** Tanggal (YYYY-MM-DD) dari Date FullCalendar; tanpa plugin zona waktu, nilai UTC-nya = jam dinding WIB. */
function ymd(date: Date): string {
    return date.toISOString().slice(0, 10);
}

function api(): CalendarApi | undefined {
    return calendar.value?.getApi();
}

function toInput(item: CalendarItem): EventInput {
    return {
        id: item.id,
        title: item.judul,
        start: item.mulai,
        allDay: false,
        url: item.url,
        extendedProps: { item },
    };
}

function visible(events: CalendarItem[]): EventInput[] {
    return events.filter((e) => !hidden.value.has(e.course_id)).map(toInput);
}

async function loadEvents(info: EventSourceFuncArg): Promise<EventInput[]> {
    const mulai = ymd(info.start);
    const sampai = ymd(info.end);
    const key = `${mulai}/${sampai}`;

    if (cache.value?.key === key) {
        return visible(cache.value.events);
    }

    failed.value = false;

    try {
        const response = await fetch(
            CalendarController.events.url({ query: { mulai, sampai } }),
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            },
        );

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        const data = (await response.json()) as CalendarResponse;
        cache.value = { key, events: data.events };

        const known = { ...courses.value };
        data.courses.forEach((c) => (known[c.id] = c));
        courses.value = known;

        return visible(data.events);
    } catch {
        failed.value = true;
        cache.value = null;

        return [];
    }
}

function toggleCourse(id: string): void {
    const next = new Set(hidden.value);

    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }

    hidden.value = next;
    api()?.refetchEvents();
}

function showAll(): void {
    hidden.value = new Set();
    api()?.refetchEvents();
}

function retry(): void {
    cache.value = null;
    api()?.refetchEvents();
}

function onEventClick(arg: EventClickArg): void {
    const e = arg.jsEvent;

    // Biarkan ctrl/cmd/shift/klik tengah membuka tab baru seperti tautan biasa.
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) {
        return;
    }

    e.preventDefault();
    router.visit(arg.event.url);
}

function onDateClick(arg: DateClickArg): void {
    if (arg.view.type === 'dayGridMonth') {
        api()?.changeView('listDay', arg.dateStr);
    }
}

function onDatesSet(arg: DatesSetArg): void {
    title.value = arg.view.title;
    view.value = arg.view.type as ViewType;
}

function itemOf(arg: EventContentArg): CalendarItem {
    return arg.event.extendedProps.item as CalendarItem;
}

function isPast(item: CalendarItem): boolean {
    return new Date(item.waktu).getTime() < Date.now();
}

function statusIcon(item: CalendarItem): LucideIcon | null {
    switch (item.status) {
        case 'dikumpulkan':
            return CircleCheck;
        case 'terlambat':
            return TriangleAlert;
        case 'dikembalikan':
            return RotateCcw;
        case 'dinilai':
            return Award;
        case 'belum':
            return isPast(item) ? TriangleAlert : CircleDashed;
        default:
            return null;
    }
}

function statusText(item: CalendarItem): string | null {
    if (!item.status_label) {
        return null;
    }

    return item.status === 'belum' && isPast(item)
        ? `${item.status_label} · lewat tenggat`
        : item.status_label;
}

function statusVariant(
    item: CalendarItem,
): 'default' | 'secondary' | 'outline' | 'destructive' {
    switch (item.status) {
        case 'dinilai':
            return 'default';
        case 'dikumpulkan':
            return 'secondary';
        case 'terlambat':
            return 'destructive';
        case 'belum':
            return isPast(item) ? 'destructive' : 'outline';
        default:
            return 'outline';
    }
}

function describe(item: CalendarItem): string {
    const parts = [
        item.judul,
        item.course,
        `Tenggat ${dateTimeFormat.format(new Date(item.waktu))} WIB`,
    ];

    if (item.draf) {
        parts.push('Draf');
    }

    const status = statusText(item);

    if (status) {
        parts.push(status);
    }

    if (item.menunggu) {
        parts.push(`${item.menunggu} jawaban menunggu dinilai`);
    }

    return parts.join(' · ');
}

function changeView(type: ViewType): void {
    api()?.changeView(type);
}

const options = {
    plugins: [dayGridPlugin, listPlugin, interactionPlugin],
    initialView: (small ? 'listMonth' : 'dayGridMonth') as ViewType,
    locale: idLocale,
    timeZone: props.zonaWaktu,
    now: nowInZone,
    firstDay: 1,
    headerToolbar: false as const,
    height: 'auto',
    dayMaxEvents: 3,
    fixedWeekCount: false,
    eventDisplay: 'block',
    eventTimeFormat: {
        hour: '2-digit' as const,
        minute: '2-digit' as const,
        hour12: false,
    },
    noEventsText: 'Tidak ada tenggat pada periode ini.',
    events: loadEvents,
    loading: (isLoading: boolean) => (loading.value = isLoading),
    datesSet: onDatesSet,
    eventClick: onEventClick,
    dateClick: onDateClick,
    eventClassNames: (arg: EventContentArg) =>
        arg.view.type.startsWith('list')
            ? ['kal-list-event']
            : [
                  'kal-event',
                  ...courseColor(itemOf(arg).warna).chip.split(' '),
                  itemOf(arg).draf ? 'opacity-70' : '',
              ].filter(Boolean),
};
</script>

<template>
    <div class="kalender flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex items-center gap-1">
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Sebelumnya"
                    @click="api()?.prev()"
                >
                    <ChevronLeft class="size-4" />
                </Button>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Berikutnya"
                    @click="api()?.next()"
                >
                    <ChevronRight class="size-4" />
                </Button>
                <Button variant="outline" @click="api()?.today()">
                    Hari ini
                </Button>
            </div>
            <h2
                class="min-w-0 flex-1 text-lg font-semibold capitalize"
                aria-live="polite"
            >
                {{ title }}
                <Spinner v-if="loading" class="ml-2 inline size-4" />
            </h2>
            <div
                class="flex items-center gap-1"
                role="group"
                aria-label="Tampilan"
            >
                <Button
                    :variant="view === 'dayGridMonth' ? 'default' : 'outline'"
                    :aria-pressed="view === 'dayGridMonth'"
                    @click="changeView('dayGridMonth')"
                >
                    <CalendarDays class="size-4" /> Bulan
                </Button>
                <Button
                    :variant="view === 'dayGridMonth' ? 'outline' : 'default'"
                    :aria-pressed="view !== 'dayGridMonth'"
                    @click="changeView('listMonth')"
                >
                    <List class="size-4" /> Agenda
                </Button>
            </div>
        </div>

        <Alert v-if="failed" variant="destructive">
            <AlertDescription class="flex flex-wrap items-center gap-2">
                Gagal memuat kalender.
                <Button variant="outline" size="sm" @click="retry">
                    Coba lagi
                </Button>
            </AlertDescription>
        </Alert>

        <div
            v-if="legend.length"
            class="flex flex-wrap items-center gap-2"
            aria-label="Filter course"
        >
            <span class="text-sm text-muted-foreground">Course:</span>
            <button
                v-for="course in legend"
                :key="course.id"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs transition-opacity hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="hidden.has(course.id) ? 'opacity-50' : ''"
                :aria-pressed="!hidden.has(course.id)"
                :title="
                    hidden.has(course.id)
                        ? `Tampilkan ${course.nama}`
                        : `Sembunyikan ${course.nama}`
                "
                @click="toggleCourse(course.id)"
            >
                <span
                    class="size-2.5 rounded-full"
                    :class="courseColor(course.warna).dot"
                    aria-hidden="true"
                />
                <span :class="hidden.has(course.id) ? 'line-through' : ''">
                    {{ course.nama }}
                </span>
            </button>
            <Button
                v-if="hidden.size"
                variant="ghost"
                size="sm"
                @click="showAll"
            >
                Tampilkan semua
            </Button>
        </div>

        <FullCalendar ref="calendar" :options="options">
            <template #eventContent="arg">
                <div
                    v-if="arg.view.type === 'dayGridMonth'"
                    class="flex min-w-0 items-center gap-1 px-1 text-xs"
                    :title="describe(itemOf(arg))"
                >
                    <component
                        :is="statusIcon(itemOf(arg))"
                        v-if="statusIcon(itemOf(arg))"
                        class="size-3.5 shrink-0"
                        aria-hidden="true"
                    />
                    <span class="shrink-0 tabular-nums">
                        {{ timeFormat.format(new Date(itemOf(arg).waktu)) }}
                    </span>
                    <span class="truncate font-medium">{{
                        arg.event.title
                    }}</span>
                    <span
                        v-if="itemOf(arg).menunggu"
                        class="ml-auto shrink-0 rounded-full bg-background/80 px-1.5 text-[10px] font-semibold text-foreground tabular-nums"
                    >
                        {{ itemOf(arg).menunggu }}
                    </span>
                    <span class="sr-only">{{ describe(itemOf(arg)) }}</span>
                </div>
                <div
                    v-else
                    class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm"
                >
                    <span
                        class="size-2.5 shrink-0 rounded-full"
                        :class="courseColor(itemOf(arg).warna).dot"
                        aria-hidden="true"
                    />
                    <span class="font-medium">{{ arg.event.title }}</span>
                    <span class="text-muted-foreground">
                        · {{ itemOf(arg).course }}
                    </span>
                    <Badge v-if="itemOf(arg).draf" variant="outline"
                        >Draf</Badge
                    >
                    <Badge
                        v-if="statusText(itemOf(arg))"
                        :variant="statusVariant(itemOf(arg))"
                        class="gap-1"
                    >
                        <component
                            :is="statusIcon(itemOf(arg))"
                            v-if="statusIcon(itemOf(arg))"
                            class="size-3"
                            aria-hidden="true"
                        />
                        {{ statusText(itemOf(arg)) }}
                    </Badge>
                    <Badge
                        v-if="itemOf(arg).menunggu"
                        variant="secondary"
                        class="gap-1"
                    >
                        <ClipboardCheck class="size-3" aria-hidden="true" />
                        {{ itemOf(arg).menunggu }} menunggu dinilai
                    </Badge>
                </div>
            </template>
        </FullCalendar>

        <p class="text-xs text-muted-foreground">
            Waktu dalam WIB (Asia/Jakarta). Klik tanggal untuk melihat agenda
            hari itu.
        </p>
    </div>
</template>

<style>
/* Menyesuaikan FullCalendar dengan tema starter kit (terang/gelap). */
.kalender .fc {
    --fc-border-color: var(--border);
    --fc-page-bg-color: var(--background);
    --fc-neutral-bg-color: var(--muted);
    --fc-neutral-text-color: var(--muted-foreground);
    --fc-list-event-hover-bg-color: var(--accent);
    --fc-today-bg-color: color-mix(in oklab, var(--primary) 7%, transparent);
    --fc-event-bg-color: transparent;
    --fc-event-border-color: transparent;
    --fc-event-text-color: inherit;
    --fc-small-font-size: 0.75rem;
    font-size: 0.875rem;
}

.kalender .fc a {
    color: inherit;
    text-decoration: none;
}

.kalender .fc .kal-event {
    border-left-width: 3px;
    border-radius: calc(var(--radius) - 4px);
    margin-top: 1px;
    padding: 1px 0;
}

.kalender .fc .kal-event:focus-visible,
.kalender .fc .kal-list-event a:focus-visible {
    outline: 2px solid var(--ring);
    outline-offset: 1px;
}

.kalender .fc .fc-list-event-graphic {
    display: none;
}

.kalender .fc .fc-list-day-cushion {
    background: var(--muted);
}

.kalender .fc .fc-daygrid-day-number,
.kalender .fc .fc-col-header-cell-cushion {
    color: var(--foreground);
}

.kalender .fc .fc-day-other .fc-daygrid-day-number {
    color: var(--muted-foreground);
}

.kalender .fc .fc-popover {
    background: var(--popover);
    color: var(--popover-foreground);
}
</style>
