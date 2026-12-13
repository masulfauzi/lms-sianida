<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import MaterialController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialController';
import { Button } from '@/components/ui/button';
import type { MateriCourseProp } from '@modules/Materi/types';

const props = defineProps<{ courseId: string; sectionId: string }>();

// Prop bersama `materiCourse` (MateriServiceProvider); server tetap memeriksa MaterialPolicy.
const page = usePage();
const can = computed(
    () =>
        (page.props.materiCourse as MateriCourseProp | null | undefined) ??
        null,
);
</script>

<template>
    <Button v-if="can?.kelola" variant="outline" size="sm" as-child>
        <Link
            :href="
                MaterialController.create({
                    course: props.courseId,
                    section: props.sectionId,
                })
            "
        >
            <Plus />
            Tambah materi
        </Link>
    </Button>
</template>
