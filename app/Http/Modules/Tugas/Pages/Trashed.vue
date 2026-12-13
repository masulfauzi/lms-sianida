<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { RotateCcw } from '@lucide/vue';
import AssignmentController from '@/actions/App/Http/Modules/Tugas/Controllers/AssignmentController';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { index } from '@/routes/course';
import CourseNav from '@modules/Course/Components/CourseNav.vue';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type { CourseAbilities, CourseSummary } from '@modules/Course/types';
import { formatDateTime, showErrors } from '@/lib/format';

const props = defineProps<{
    course: CourseSummary;
    items: {
        id: string;
        judul: string;
        cara_kumpul_label: string;
        section: string | null;
        deleted_at: string | null;
    }[];
    can: CourseAbilities;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course, {
    title: 'Tugas terhapus',
    href: AssignmentController.trashed(props.course.id),
});

function restore(id: string): void {
    router.patch(
        AssignmentController.restore(id).url,
        {},
        { preserveScroll: true, onError: showErrors },
    );
}
</script>

<template>
    <Head :title="`Tugas terhapus ${course.nama}`" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            :title="course.nama"
            description="Tugas terhapus di section yang masih ada. Memulihkan tugas juga memulihkan berkas instruksi, jawaban siswa, dan nilai yang terhapus bersamanya."
        />

        <CourseNav :course-id="course.id" :can="can" active="tugas-terhapus" />

        <Card>
            <CardContent class="flex flex-col gap-2">
                <div
                    v-for="item in items"
                    :key="item.id"
                    class="flex flex-wrap items-center gap-3 rounded-lg border px-3 py-2"
                >
                    <div class="flex min-w-0 flex-1 flex-col">
                        <span class="font-medium">{{ item.judul }}</span>
                        <span class="text-xs text-muted-foreground">
                            {{ item.section }} · {{ item.cara_kumpul_label }} ·
                            dihapus {{ formatDateTime(item.deleted_at) }}
                        </span>
                    </div>
                    <Button
                        variant="outline"
                        size="sm"
                        @click="restore(item.id)"
                    >
                        <RotateCcw />
                        Pulihkan
                    </Button>
                </div>
                <p
                    v-if="items.length === 0"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    Tidak ada tugas terhapus.
                </p>
            </CardContent>
        </Card>
    </div>
</template>
