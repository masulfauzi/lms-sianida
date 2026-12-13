<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import AssignmentController from '@/actions/App/Http/Modules/Tugas/Controllers/AssignmentController';
import { Button } from '@/components/ui/button';
import type { TugasCourseProp } from '@modules/Tugas/types';

const props = defineProps<{ courseId: string; sectionId: string }>();

// Prop bersama `tugasCourse` (TugasServiceProvider); server tetap memeriksa AssignmentPolicy.
const page = usePage();
const can = computed(
    () =>
        (page.props.tugasCourse as TugasCourseProp | null | undefined) ?? null,
);
</script>

<template>
    <Button v-if="can?.kelola" variant="outline" size="sm" as-child>
        <Link
            :href="
                AssignmentController.create({
                    course: props.courseId,
                    section: props.sectionId,
                })
            "
        >
            <Plus />
            Tambah tugas
        </Link>
    </Button>
</template>
