<script setup lang="ts">
import { Download, ExternalLink, Paperclip, X } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { formatSize } from '@modules/Materi/Components/format';
import type { AttachmentItem } from '@modules/Materi/types';

defineProps<{
    items: AttachmentItem[];
    /** Tampilkan tombol lepas berkas (form ubah materi). */
    removable?: boolean;
}>();

const emit = defineEmits<{ remove: [item: AttachmentItem] }>();
</script>

<template>
    <ul class="flex flex-col gap-2">
        <li
            v-for="item in items"
            :key="item.id"
            class="flex items-center gap-3 rounded-lg border px-3 py-2"
        >
            <Paperclip class="size-4 shrink-0 text-muted-foreground" />
            <div class="flex min-w-0 flex-1 flex-col">
                <span class="truncate text-sm font-medium">
                    {{ item.nama_asli }}
                </span>
                <span class="text-xs text-muted-foreground">
                    {{ formatSize(item.ukuran) }}
                </span>
            </div>
            <Button variant="ghost" size="sm" as-child>
                <a
                    :href="item.url"
                    :target="item.inline ? '_blank' : undefined"
                    rel="noopener"
                >
                    <ExternalLink v-if="item.inline" />
                    <Download v-else />
                    {{ item.inline ? 'Buka' : 'Unduh' }}
                </a>
            </Button>
            <Button
                v-if="removable"
                type="button"
                variant="ghost"
                size="icon"
                class="text-destructive"
                :aria-label="`Lepas ${item.nama_asli}`"
                @click="emit('remove', item)"
            >
                <X />
            </Button>
        </li>
    </ul>
</template>
