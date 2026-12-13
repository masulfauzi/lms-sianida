<script setup lang="ts">
import {
    ChevronUp,
    Download,
    ExternalLink,
    Eye,
    Paperclip,
    X,
} from '@lucide/vue';
import { reactive } from 'vue';
import AttachmentPreview from '@/components/AttachmentPreview.vue';
import { Button } from '@/components/ui/button';
import { formatSize } from '@/lib/format';
import type { AttachmentItem } from '@/types';

const props = defineProps<{
    items: AttachmentItem[];
    /** Tampilkan tombol lepas berkas (form ubah materi). Pratinjau tidak ditampilkan di form. */
    removable?: boolean;
}>();

const emit = defineEmits<{ remove: [item: AttachmentItem] }>();

/** Lampiran yang pratinjaunya sedang dibuka (penampil pdf.js dimuat saat dibuka). */
const open = reactive(new Set<string>());

function toggle(item: AttachmentItem): void {
    if (open.has(item.id)) {
        open.delete(item.id);
    } else {
        open.add(item.id);
    }
}

function previewable(item: AttachmentItem): boolean {
    return !props.removable && item.pratinjau !== null;
}
</script>

<template>
    <ul class="flex flex-col gap-2">
        <li
            v-for="item in items"
            :key="item.id"
            class="flex flex-col gap-3 rounded-lg border px-3 py-2"
        >
            <div class="flex items-center gap-3">
                <Paperclip class="size-4 shrink-0 text-muted-foreground" />
                <div class="flex min-w-0 flex-1 flex-col">
                    <span class="truncate text-sm font-medium">
                        {{ item.nama_asli }}
                    </span>
                    <span class="text-xs text-muted-foreground">
                        {{ formatSize(item.ukuran) }}
                    </span>
                </div>
                <Button
                    v-if="previewable(item)"
                    type="button"
                    variant="ghost"
                    size="sm"
                    :aria-expanded="open.has(item.id)"
                    @click="toggle(item)"
                >
                    <ChevronUp v-if="open.has(item.id)" />
                    <Eye v-else />
                    {{ open.has(item.id) ? 'Tutup' : 'Pratinjau' }}
                </Button>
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
            </div>
            <AttachmentPreview
                v-if="previewable(item) && open.has(item.id)"
                :item="item"
            />
        </li>
    </ul>
</template>
