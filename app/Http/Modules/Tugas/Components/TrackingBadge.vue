<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import {
    trackingLabel,
    trackingVariant,
} from '@modules/Tugas/Components/status';
import type { TrackingStatus } from '@modules/Tugas/types';

defineProps<{ status: TrackingStatus }>();
</script>

<template>
    <Badge :variant="trackingVariant(status)">
        {{ trackingLabel[status] }}
    </Badge>
</template>
