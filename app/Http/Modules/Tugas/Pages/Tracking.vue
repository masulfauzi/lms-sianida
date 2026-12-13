<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import AssignmentController from '@/actions/App/Http/Modules/Tugas/Controllers/AssignmentController';
import GradingController from '@/actions/App/Http/Modules/Tugas/Controllers/GradingController';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDateTime, showErrors } from '@/lib/format';
import { index } from '@/routes/course';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type { CourseSummary } from '@modules/Course/types';
import TrackingBadge from '@modules/Tugas/Components/TrackingBadge.vue';
import { trackingLabel } from '@modules/Tugas/Components/status';
import type {
    CaraKumpul,
    TrackingCounts,
    TrackingRow,
    TrackingStatus,
} from '@modules/Tugas/types';

const props = defineProps<{
    course: CourseSummary;
    section: { id: string; judul: string };
    assignment: {
        id: string;
        judul: string;
        terbit: boolean;
        cara_kumpul: CaraKumpul;
        cara_kumpul_label: string;
        tenggat: string | null;
        nilai_maks: number;
    };
    counts: TrackingCounts;
    rows: TrackingRow[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course, {
    title: `Pengumpulan ${props.assignment.judul}`,
    href: GradingController.tracking(props.assignment.id),
});

type Filter = 'semua' | TrackingStatus;
const filter = ref<Filter>('semua');
const statuses: TrackingStatus[] = [
    'belum',
    'dikumpulkan',
    'terlambat',
    'dikembalikan',
    'dinilai',
];

const filters = computed<{ value: Filter; label: string }[]>(() => [
    { value: 'semua', label: `Semua (${props.counts.siswa})` },
    ...statuses.map((s) => ({
        value: s,
        label: `${trackingLabel[s]} (${props.counts[s]})`,
    })),
]);

const visible = computed(() =>
    props.rows.filter(
        (row) => filter.value === 'semua' || row.status === filter.value,
    ),
);

/** Nilai cepat per siswa (string input). */
const nilai = reactive<Record<string, string>>(
    Object.fromEntries(props.rows.map((r) => [r.user_id, r.nilai ?? ''])),
);
const saving = ref<string | null>(null);

function grade(row: TrackingRow): void {
    saving.value = row.user_id;
    router.put(
        GradingController.grade({
            assignment: props.assignment.id,
            siswa: row.user_id,
        }).url,
        { nilai: nilai[row.user_id], umpan_balik: row.umpan_balik },
        {
            preserveScroll: true,
            onError: showErrors,
            onFinish: () => (saving.value = null),
        },
    );
}
</script>

<template>
    <Head :title="`Pengumpulan ${assignment.judul}`" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            :title="`Pengumpulan: ${assignment.judul}`"
            :description="`${section.judul} · ${assignment.cara_kumpul_label}${assignment.tenggat ? ` · tenggat ${formatDateTime(assignment.tenggat)}` : ''}${assignment.terbit ? '' : ' · Draf'}`"
        />

        <div class="grid gap-4 sm:grid-cols-3 lg:grid-cols-6">
            <Card
                v-for="stat in [
                    { label: 'Siswa', value: counts.siswa },
                    ...statuses.map((s) => ({
                        label: trackingLabel[s],
                        value: counts[s],
                    })),
                ]"
                :key="stat.label"
            >
                <CardHeader>
                    <CardTitle
                        class="text-sm font-normal text-muted-foreground"
                    >
                        {{ stat.label }}
                    </CardTitle>
                    <p class="text-2xl font-semibold">{{ stat.value }}</p>
                </CardHeader>
            </Card>
        </div>

        <div class="flex flex-wrap gap-1" role="tablist">
            <Button
                v-for="f in filters"
                :key="f.value"
                size="sm"
                role="tab"
                :aria-selected="filter === f.value"
                :variant="filter === f.value ? 'secondary' : 'ghost'"
                @click="filter = f.value"
            >
                {{ f.label }}
            </Button>
        </div>

        <Card>
            <CardContent class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-muted-foreground">
                        <tr>
                            <th class="py-2 pr-4 font-medium">Siswa</th>
                            <th class="py-2 pr-4 font-medium">Status</th>
                            <th class="py-2 pr-4 font-medium">Dikumpulkan</th>
                            <th class="py-2 pr-4 font-medium">
                                Nilai (maks. {{ assignment.nilai_maks }})
                            </th>
                            <th class="py-2 font-medium"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in visible"
                            :key="row.user_id"
                            class="border-t"
                        >
                            <td class="py-2 pr-4">
                                <div class="font-medium">{{ row.name }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ row.email }}
                                </div>
                            </td>
                            <td class="py-2 pr-4">
                                <TrackingBadge :status="row.status" />
                            </td>
                            <td class="py-2 pr-4">
                                {{ formatDateTime(row.dikumpulkan_pada) }}
                            </td>
                            <td class="py-2 pr-4">
                                <form
                                    class="flex items-center gap-2"
                                    @submit.prevent="grade(row)"
                                >
                                    <Input
                                        v-model="nilai[row.user_id]"
                                        type="number"
                                        min="0"
                                        :max="assignment.nilai_maks"
                                        step="0.01"
                                        class="w-24"
                                        required
                                        :aria-label="`Nilai ${row.name}`"
                                    />
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="outline"
                                        :disabled="saving === row.user_id"
                                    >
                                        Simpan
                                    </Button>
                                </form>
                            </td>
                            <td class="py-2 text-right">
                                <Button variant="ghost" size="sm" as-child>
                                    <Link
                                        :href="
                                            GradingController.submission({
                                                assignment: assignment.id,
                                                siswa: row.user_id,
                                            })
                                        "
                                    >
                                        <Eye />
                                        {{
                                            row.ada_jawaban
                                                ? 'Lihat jawaban'
                                                : 'Detail'
                                        }}
                                    </Link>
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="visible.length === 0">
                            <td
                                colspan="5"
                                class="py-6 text-center text-muted-foreground"
                            >
                                {{
                                    rows.length === 0
                                        ? 'Belum ada siswa di course ini.'
                                        : 'Tidak ada siswa pada kelompok ini.'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </CardContent>
        </Card>

        <div>
            <Button variant="secondary" as-child>
                <Link :href="AssignmentController.show(assignment.id)">
                    Kembali ke tugas
                </Link>
            </Button>
        </div>
    </div>
</template>
