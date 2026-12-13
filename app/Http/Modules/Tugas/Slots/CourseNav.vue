<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AssignmentController from '@/actions/App/Http/Modules/Tugas/Controllers/AssignmentController';
import GradingController from '@/actions/App/Http/Modules/Tugas/Controllers/GradingController';
import { Button } from '@/components/ui/button';
import type { TugasCourseProp } from '@modules/Tugas/types';

defineProps<{ courseId: string; active: string }>();

const page = usePage();
const can = computed(
    () =>
        (page.props.tugasCourse as TugasCourseProp | null | undefined) ?? null,
);
</script>

<template>
    <Button
        v-if="can?.nilai"
        :variant="active === 'rekap-tugas' ? 'secondary' : 'ghost'"
        size="sm"
        as-child
    >
        <Link :href="GradingController.recap(courseId)">Rekap tugas</Link>
    </Button>
    <Button
        v-if="can?.kelola"
        :variant="active === 'tugas-terhapus' ? 'secondary' : 'ghost'"
        size="sm"
        as-child
    >
        <Link :href="AssignmentController.trashed(courseId)">
            Tugas terhapus
        </Link>
    </Button>
</template>
