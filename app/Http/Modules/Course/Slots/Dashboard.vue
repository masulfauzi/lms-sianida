<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/course';
import CourseCardItem from '@modules/Course/Components/CourseCardItem.vue';
import type { CourseSayaProp } from '@modules/Course/types';

// Prop bersama `courseSaya` hanya diisi di halaman dashboard (CourseServiceProvider).
const page = usePage();
const data = computed(
    () => (page.props.courseSaya as CourseSayaProp | null | undefined) ?? null,
);
</script>

<template>
    <section v-if="data" class="flex flex-col gap-3">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-lg font-semibold">
                {{ data.semua ? 'Course periode ini' : 'Course saya' }}
            </h2>
            <Button variant="link" size="sm" as-child>
                <Link :href="index()">Lihat semua</Link>
            </Button>
        </div>
        <div
            v-if="data.items.length"
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
        >
            <CourseCardItem
                v-for="course in data.items"
                :key="course.id"
                :course="course"
                :show-status="data.semua || course.peran_saya === 'guru'"
            />
        </div>
        <p
            v-else
            class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Belum ada course pada periode ini.
        </p>
    </section>
</template>
