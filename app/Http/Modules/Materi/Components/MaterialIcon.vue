<script setup lang="ts">
import { FileText, Link2, Paperclip, PlayCircle } from '@lucide/vue';
import type { MaterialType } from '@modules/Materi/types';

defineProps<{ jenis: MaterialType }>();
</script>

<template>
    <FileText v-if="jenis === 'teks'" />
    <Paperclip v-else-if="jenis === 'file'" />
    <Link2 v-else-if="jenis === 'tautan'" />
    <PlayCircle v-else />
</template>
