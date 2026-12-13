<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { CalendarClock, ClipboardCheck, Clock } from '@lucide/vue';
import { computed } from 'vue';
import AssignmentController from '@/actions/App/Http/Modules/Tugas/Controllers/AssignmentController';
import GradingController from '@/actions/App/Http/Modules/Tugas/Controllers/GradingController';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDateTime } from '@/lib/format';
import { index as kalender } from '@/routes/kalender';
import type { TugasDashboardProp } from '@modules/Tugas/types';

// Prop bersama `tugasDashboard` hanya diisi di halaman dashboard (TugasServiceProvider).
const page = usePage();
const data = computed(
    () =>
        (page.props.tugasDashboard as TugasDashboardProp | null | undefined) ??
        null,
);
// Hanya tampilan; halaman kalender memeriksa permission kalender.lihat di server.
const canCalendar = computed(() =>
    page.props.auth.permissions.includes('kalender.lihat'),
);
</script>

<template>
    <div
        v-if="data && (data.tenggat || data.menunggu)"
        class="grid gap-4 md:grid-cols-2"
    >
        <Card v-if="data.tenggat">
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <Clock class="size-4" /> Tenggat tugas terdekat
                    <Link
                        v-if="canCalendar"
                        :href="kalender()"
                        class="ml-auto flex items-center gap-1 text-sm font-normal text-muted-foreground hover:text-foreground hover:underline"
                    >
                        <CalendarClock class="size-4" /> Kalender
                    </Link>
                </CardTitle>
            </CardHeader>
            <CardContent>
                <ul v-if="data.tenggat.length" class="flex flex-col gap-2">
                    <li
                        v-for="item in data.tenggat"
                        :key="item.id"
                        class="flex flex-wrap items-center gap-2 text-sm"
                    >
                        <Link
                            :href="AssignmentController.show(item.id)"
                            class="font-medium hover:underline"
                        >
                            {{ item.judul }}
                        </Link>
                        <span class="text-muted-foreground">
                            · {{ item.course }}
                        </span>
                        <Badge
                            v-if="item.revisi"
                            variant="secondary"
                            class="ml-auto"
                        >
                            Perlu revisi
                        </Badge>
                        <Badge
                            v-else
                            :variant="
                                item.terlambat ? 'destructive' : 'outline'
                            "
                            class="ml-auto"
                        >
                            {{ item.terlambat ? 'Lewat tenggat' : 'Tenggat' }}
                            {{ formatDateTime(item.tenggat) }}
                        </Badge>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    Tidak ada tugas yang menunggu dikumpulkan.
                </p>
            </CardContent>
        </Card>

        <Card v-if="data.menunggu">
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <ClipboardCheck class="size-4" /> Menunggu dinilai
                    <Badge variant="secondary">{{ data.menunggu.total }}</Badge>
                    <Link
                        v-if="canCalendar"
                        :href="kalender()"
                        class="ml-auto flex items-center gap-1 text-sm font-normal text-muted-foreground hover:text-foreground hover:underline"
                    >
                        <CalendarClock class="size-4" /> Kalender
                    </Link>
                </CardTitle>
            </CardHeader>
            <CardContent>
                <ul
                    v-if="data.menunggu.items.length"
                    class="flex flex-col gap-2"
                >
                    <li
                        v-for="item in data.menunggu.items"
                        :key="item.id"
                        class="flex flex-wrap items-center gap-2 text-sm"
                    >
                        <Link
                            :href="GradingController.tracking(item.id)"
                            class="font-medium hover:underline"
                        >
                            {{ item.judul }}
                        </Link>
                        <span class="text-muted-foreground">
                            · {{ item.course }}
                        </span>
                        <Badge variant="outline" class="ml-auto">
                            {{ item.menunggu }} jawaban
                        </Badge>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    Semua jawaban yang dikumpulkan sudah dinilai.
                </p>
            </CardContent>
        </Card>
    </div>
</template>
