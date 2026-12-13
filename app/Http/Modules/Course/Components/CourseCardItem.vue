<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { GraduationCap, Users } from '@lucide/vue';
import CourseController from '@/actions/App/Http/Modules/Course/Controllers/CourseController';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import StatusBadge from '@modules/Course/Components/StatusBadge.vue';
import type { CourseCard } from '@modules/Course/types';

defineProps<{ course: CourseCard; showStatus?: boolean }>();
</script>

<template>
    <Card class="relative h-full transition-colors hover:bg-muted/40">
        <CardHeader>
            <div class="flex items-start justify-between gap-2">
                <CardTitle class="text-base leading-snug">
                    <Link
                        v-if="!course.deleted_at"
                        :href="CourseController.show(course.id)"
                        class="after:absolute after:inset-0"
                    >
                        {{ course.nama }}
                    </Link>
                    <span v-else>{{ course.nama }}</span>
                </CardTitle>
                <StatusBadge
                    v-if="showStatus"
                    :status="course.status"
                    :label="course.status_label"
                />
            </div>
            <CardDescription v-if="course.kode">
                {{ course.kode }}
            </CardDescription>
        </CardHeader>
        <CardContent class="flex flex-col gap-2 text-sm text-muted-foreground">
            <p v-if="course.deskripsi" class="line-clamp-2">
                {{ course.deskripsi }}
            </p>
            <p class="flex items-center gap-2">
                <GraduationCap class="size-4 shrink-0" />
                <span class="truncate">
                    {{ course.guru.length ? course.guru.join(', ') : '—' }}
                </span>
            </p>
            <p class="flex items-center gap-2">
                <Users class="size-4 shrink-0" />
                {{ course.siswa_count }} siswa
            </p>
        </CardContent>
    </Card>
</template>
