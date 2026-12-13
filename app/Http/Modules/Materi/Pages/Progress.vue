<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import MaterialTrackingController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialTrackingController';
import Heading from '@/components/Heading.vue';
import { Card, CardContent } from '@/components/ui/card';
import { index } from '@/routes/course';
import CourseNav from '@modules/Course/Components/CourseNav.vue';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type { CourseAbilities, CourseSummary } from '@modules/Course/types';
import type { ProgressRow } from '@modules/Materi/types';

const props = defineProps<{
    course: CourseSummary;
    /** Materi terbit yang terlihat siswa. */
    total: number;
    rows: ProgressRow[];
    can: CourseAbilities;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course, {
    title: 'Progress',
    href: MaterialTrackingController.progress(props.course.id),
});
</script>

<template>
    <Head :title="`Progress ${course.nama}`" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            :title="course.nama"
            :description="`Progress materi siswa: materi selesai dari ${total} materi terbit.`"
        />

        <CourseNav :course-id="course.id" :can="can" active="progress" />

        <Card>
            <CardContent class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-muted-foreground">
                        <tr>
                            <th class="py-2 pr-4 font-medium">Siswa</th>
                            <th class="py-2 pr-4 font-medium">Dibuka</th>
                            <th class="py-2 pr-4 font-medium">Selesai</th>
                            <th class="w-1/3 py-2 font-medium">Progress</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in rows"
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
                                {{ row.dibuka }} / {{ total }}
                            </td>
                            <td class="py-2 pr-4">
                                {{ row.selesai }} / {{ total }}
                            </td>
                            <td class="py-2">
                                <div class="flex items-center gap-2">
                                    <div
                                        class="h-2 flex-1 overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        :aria-valuenow="row.persen"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                        :aria-label="`Progress ${row.name}`"
                                    >
                                        <div
                                            class="h-full bg-primary"
                                            :style="{ width: `${row.persen}%` }"
                                        />
                                    </div>
                                    <span class="w-10 text-right tabular-nums">
                                        {{ row.persen }}%
                                    </span>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="rows.length === 0">
                            <td
                                colspan="4"
                                class="py-6 text-center text-muted-foreground"
                            >
                                Belum ada siswa di course ini.
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p
                    v-if="rows.length && total === 0"
                    class="pt-4 text-sm text-muted-foreground"
                >
                    Belum ada materi terbit yang terlihat siswa.
                </p>
            </CardContent>
        </Card>
    </div>
</template>
