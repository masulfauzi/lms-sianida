<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import MaterialController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialController';
import MaterialTrackingController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialTrackingController';
import { Button } from '@/components/ui/button';
import type { MateriCourseProp } from '@modules/Materi/types';

defineProps<{ courseId: string; active: string }>();

const page = usePage();
const can = computed(
    () =>
        (page.props.materiCourse as MateriCourseProp | null | undefined) ??
        null,
);
</script>

<template>
    <Button
        v-if="can?.tracking"
        :variant="active === 'progress' ? 'secondary' : 'ghost'"
        size="sm"
        as-child
    >
        <Link :href="MaterialTrackingController.progress(courseId)">
            Progress
        </Link>
    </Button>
    <Button
        v-if="can?.kelola"
        :variant="active === 'materi-terhapus' ? 'secondary' : 'ghost'"
        size="sm"
        as-child
    >
        <Link :href="MaterialController.trashed(courseId)">
            Materi terhapus
        </Link>
    </Button>
</template>
