<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import MaterialController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialController';
import MaterialTrackingController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialTrackingController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { index } from '@/routes/course';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type { CourseSummary } from '@modules/Course/types';
import { formatDateTime } from '@modules/Materi/Components/format';
import type { TrackingRow } from '@modules/Materi/types';

const props = defineProps<{
    course: CourseSummary;
    section: { id: string; judul: string };
    material: {
        id: string;
        judul: string;
        terbit: boolean;
        jenis_label: string;
    };
    counts: {
        siswa: number;
        dibuka: number;
        belum_dibuka: number;
        selesai: number;
    };
    rows: TrackingRow[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course, {
    title: `Tracking ${props.material.judul}`,
    href: MaterialTrackingController.material(props.material.id),
});

type Filter = 'semua' | 'belum' | 'dibuka' | 'selesai';
const filter = ref<Filter>('semua');

const filters = computed<{ value: Filter; label: string }[]>(() => [
    { value: 'semua', label: `Semua (${props.counts.siswa})` },
    { value: 'belum', label: `Belum membuka (${props.counts.belum_dibuka})` },
    { value: 'dibuka', label: `Sudah membuka (${props.counts.dibuka})` },
    { value: 'selesai', label: `Selesai (${props.counts.selesai})` },
]);

const visible = computed(() =>
    props.rows.filter((row) => {
        switch (filter.value) {
            case 'belum':
                return row.status === 'belum';
            case 'dibuka':
                return row.status !== 'belum';
            case 'selesai':
                return row.status === 'selesai';
            default:
                return true;
        }
    }),
);

const statusLabel: Record<TrackingRow['status'], string> = {
    belum: 'Belum membuka',
    dibuka: 'Sudah membuka',
    selesai: 'Selesai',
};
</script>

<template>
    <Head :title="`Tracking ${material.judul}`" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            :title="`Tracking: ${material.judul}`"
            :description="`${section.judul} · ${material.jenis_label}${material.terbit ? '' : ' · Draf'}`"
        />

        <div class="grid gap-4 sm:grid-cols-4">
            <Card
                v-for="stat in [
                    { label: 'Siswa', value: counts.siswa },
                    { label: 'Sudah membuka', value: counts.dibuka },
                    { label: 'Belum membuka', value: counts.belum_dibuka },
                    { label: 'Selesai', value: counts.selesai },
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
                            <th class="py-2 pr-4 font-medium">
                                Pertama dibuka
                            </th>
                            <th class="py-2 pr-4 font-medium">
                                Terakhir dibuka
                            </th>
                            <th class="py-2 font-medium">Selesai</th>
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
                                <Badge
                                    :variant="
                                        row.status === 'selesai'
                                            ? 'default'
                                            : row.status === 'dibuka'
                                              ? 'secondary'
                                              : 'outline'
                                    "
                                >
                                    {{ statusLabel[row.status] }}
                                </Badge>
                            </td>
                            <td class="py-2 pr-4">
                                {{ formatDateTime(row.pertama_dibuka) }}
                            </td>
                            <td class="py-2 pr-4">
                                {{ formatDateTime(row.terakhir_dibuka) }}
                            </td>
                            <td class="py-2">
                                {{ formatDateTime(row.selesai_pada) }}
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
                <a :href="MaterialController.show(material.id).url">
                    Kembali ke materi
                </a>
            </Button>
        </div>
    </div>
</template>
