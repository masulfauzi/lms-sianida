<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import GradingController from '@/actions/App/Http/Modules/Tugas/Controllers/GradingController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatDateTime } from '@/lib/format';
import { index } from '@/routes/course';
import CourseNav from '@modules/Course/Components/CourseNav.vue';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type { CourseAbilities, CourseSummary } from '@modules/Course/types';
import { formatNilai, trackingLabel } from '@modules/Tugas/Components/status';
import type {
    RecapAssignment,
    RecapRow,
    TrackingStatus,
} from '@modules/Tugas/types';

const props = defineProps<{
    course: CourseSummary;
    assignments: RecapAssignment[];
    rows: RecapRow[];
    /** Jumlah tugas terbit (penyebut progress). */
    total_terbit: number;
    can: CourseAbilities;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course, {
    title: 'Rekap tugas',
    href: GradingController.recap(props.course.id),
});

const cellClass: Record<TrackingStatus, string> = {
    belum: 'text-muted-foreground',
    dikumpulkan: 'text-foreground',
    terlambat: 'text-destructive',
    dikembalikan: 'text-amber-600 dark:text-amber-400',
    dinilai: 'font-medium text-foreground',
};

function cell(row: RecapRow, assignment: RecapAssignment) {
    return (
        row.cells[assignment.id] ?? { status: 'belum' as const, nilai: null }
    );
}
</script>

<template>
    <Head :title="`Rekap tugas ${course.nama}`" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="course.nama"
                :description="`Rekap tugas siswa: nilai (bila sudah dinilai) atau status pengumpulan per tugas. Progress dihitung dari ${total_terbit} tugas terbit.`"
            />
            <!-- Unduhan berkas biasa (bukan kunjungan Inertia). -->
            <Button variant="outline" as-child>
                <a
                    :href="GradingController.exportRecap.url(course.id)"
                    download
                >
                    <Download />
                    Unduh Excel
                </a>
            </Button>
        </div>

        <CourseNav :course-id="course.id" :can="can" active="rekap-tugas" />

        <Card>
            <CardContent class="overflow-x-auto">
                <p
                    v-if="assignments.length === 0"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    Belum ada tugas di course ini.
                </p>
                <p
                    v-else-if="rows.length === 0"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    Belum ada siswa di course ini.
                </p>
                <table v-else class="w-full text-sm">
                    <thead class="text-left align-bottom text-muted-foreground">
                        <tr>
                            <th
                                class="sticky left-0 bg-card py-2 pr-4 font-medium"
                            >
                                Siswa
                            </th>
                            <th class="py-2 pr-4 font-medium whitespace-nowrap">
                                Dikumpulkan
                            </th>
                            <th class="py-2 pr-4 font-medium whitespace-nowrap">
                                Rata-rata
                            </th>
                            <th
                                v-for="a in assignments"
                                :key="a.id"
                                class="min-w-32 py-2 pr-4 font-medium"
                            >
                                <Link
                                    :href="GradingController.tracking(a.id)"
                                    class="hover:underline"
                                >
                                    {{ a.judul }}
                                </Link>
                                <div class="text-xs font-normal">
                                    {{ a.section }} · maks
                                    {{ a.nilai_maks }}
                                </div>
                                <div
                                    v-if="a.tenggat"
                                    class="text-xs font-normal"
                                >
                                    Tenggat {{ formatDateTime(a.tenggat) }}
                                </div>
                                <Badge
                                    v-if="!a.terbit"
                                    variant="outline"
                                    class="mt-1"
                                >
                                    Draf
                                </Badge>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in rows"
                            :key="row.user_id"
                            class="border-t"
                        >
                            <td class="sticky left-0 bg-card py-2 pr-4">
                                <div class="font-medium">{{ row.name }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ row.email }}
                                </div>
                            </td>
                            <td class="py-2 pr-4 whitespace-nowrap">
                                {{ row.selesai }} / {{ total_terbit }}
                            </td>
                            <td class="py-2 pr-4 whitespace-nowrap">
                                {{
                                    row.rata_rata === null
                                        ? '—'
                                        : `${row.rata_rata.toLocaleString('id-ID')}%`
                                }}
                            </td>
                            <td
                                v-for="a in assignments"
                                :key="a.id"
                                class="py-2 pr-4"
                                :class="cellClass[cell(row, a).status]"
                            >
                                <Link
                                    :href="
                                        GradingController.submission({
                                            assignment: a.id,
                                            siswa: row.user_id,
                                        })
                                    "
                                    class="hover:underline"
                                    :title="trackingLabel[cell(row, a).status]"
                                >
                                    {{
                                        cell(row, a).status === 'dinilai'
                                            ? formatNilai(cell(row, a).nilai)
                                            : trackingLabel[cell(row, a).status]
                                    }}
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </CardContent>
        </Card>

        <p class="text-xs text-muted-foreground">
            Hanya baca. Unduhan Excel memuat tugas terbit saja: sheet Nilai
            (nilai dan rata-rata) dan sheet Status (status pengumpulan).
        </p>
    </div>
</template>
