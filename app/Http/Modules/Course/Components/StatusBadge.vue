<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { CourseStatus } from '@modules/Course/types';

defineProps<{ status: CourseStatus; label: string }>();
</script>

<template>
    <Badge
        :variant="
            status === 'terbit'
                ? 'default'
                : status === 'draft'
                  ? 'secondary'
                  : 'outline'
        "
    >
        {{ label }}
    </Badge>
</template>
