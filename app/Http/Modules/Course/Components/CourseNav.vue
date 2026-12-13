<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CourseController from '@/actions/App/Http/Modules/Course/Controllers/CourseController';
import CourseMemberController from '@/actions/App/Http/Modules/Course/Controllers/CourseMemberController';
import ModuleSlot from '@/components/ModuleSlot.vue';
import { Button } from '@/components/ui/button';
import type { CourseAbilities } from '@modules/Course/types';

defineProps<{
    courseId: string;
    can: CourseAbilities;
    /** 'detail' | 'anggota' | 'pengaturan', atau nama tab dari slot CourseNav modul lain. */
    active: string;
}>();
</script>

<template>
    <nav
        v-if="can.manageMembers || can.update"
        class="flex flex-wrap gap-1 border-b pb-2"
        aria-label="Navigasi course"
    >
        <Button
            :variant="active === 'detail' ? 'secondary' : 'ghost'"
            size="sm"
            as-child
        >
            <Link :href="CourseController.show(courseId)">Detail</Link>
        </Button>
        <Button
            v-if="can.manageMembers"
            :variant="active === 'anggota' ? 'secondary' : 'ghost'"
            size="sm"
            as-child
        >
            <Link :href="CourseMemberController.index(courseId)">Anggota</Link>
        </Button>
        <Button
            v-if="can.update"
            :variant="active === 'pengaturan' ? 'secondary' : 'ghost'"
            size="sm"
            as-child
        >
            <Link :href="CourseController.edit(courseId)">Pengaturan</Link>
        </Button>
        <!-- Tab tambahan dari modul hilir (mis. Progress dari modul Materi). -->
        <ModuleSlot name="CourseNav" :course-id="courseId" :active="active" />
    </nav>
</template>
