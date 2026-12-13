<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    CheckCircle2,
    Circle,
    CircleDot,
    Eye,
    EyeOff,
    Pencil,
} from '@lucide/vue';
import MaterialController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import MaterialIcon from '@modules/Materi/Components/MaterialIcon.vue';
import { showErrors } from '@modules/Materi/Components/format';
import type { MaterialSectionItem } from '@modules/Materi/types';

/**
 * Satu materi di daftar isi section halaman course (dirender lewat ModuleSlot "SectionItem").
 * `first`/`last` dihitung Course dari gabungan semua item section (materi dan tugas).
 */
const props = defineProps<{
    item: MaterialSectionItem;
    courseId: string;
    sectionId: string;
    first: boolean;
    last: boolean;
}>();

function move(arah: 'naik' | 'turun'): void {
    router.patch(
        MaterialController.move(props.item.id).url,
        { arah },
        { preserveScroll: true, onError: showErrors },
    );
}

function togglePublish(): void {
    router.patch(
        MaterialController.setPublished(props.item.id).url,
        { aktif: !props.item.terbit },
        { preserveScroll: true, onError: showErrors },
    );
}
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-3 rounded-lg border px-3 py-2"
        :class="{ 'border-dashed opacity-80': !item.terbit }"
    >
        <MaterialIcon
            :jenis="item.jenis"
            class="size-5 shrink-0 text-muted-foreground"
        />
        <div class="flex min-w-0 flex-1 flex-col">
            <Link
                :href="MaterialController.show(item.id)"
                class="truncate font-medium hover:underline"
            >
                {{ item.judul }}
            </Link>
            <span class="text-xs text-muted-foreground">
                {{ item.jenis_label }}
                <template v-if="item.jenis === 'file'">
                    · {{ item.lampiran_count }} berkas
                </template>
            </span>
        </div>

        <Badge v-if="!item.terbit" variant="secondary">Draf</Badge>

        <span
            v-if="item.selesai === true"
            class="flex items-center gap-1 text-xs text-green-700 dark:text-green-400"
        >
            <CheckCircle2 class="size-4" /> Selesai
        </span>
        <span
            v-else-if="item.selesai === false"
            class="flex items-center gap-1 text-xs text-muted-foreground"
        >
            <CircleDot class="size-4" /> Dibuka
        </span>
        <span
            v-else-if="!item.kelola"
            class="flex items-center gap-1 text-xs text-muted-foreground"
        >
            <Circle class="size-4" /> Belum dibuka
        </span>

        <div v-if="item.kelola" class="flex gap-1">
            <Button
                variant="ghost"
                size="icon"
                :disabled="first"
                :aria-label="`Naikkan ${item.judul}`"
                @click="move('naik')"
            >
                <ArrowUp />
            </Button>
            <Button
                variant="ghost"
                size="icon"
                :disabled="last"
                :aria-label="`Turunkan ${item.judul}`"
                @click="move('turun')"
            >
                <ArrowDown />
            </Button>
            <Button
                variant="ghost"
                size="icon"
                :aria-label="
                    item.terbit
                        ? `Jadikan draf ${item.judul}`
                        : `Terbitkan ${item.judul}`
                "
                :title="item.terbit ? 'Jadikan draf' : 'Terbitkan'"
                @click="togglePublish"
            >
                <EyeOff v-if="item.terbit" />
                <Eye v-else />
            </Button>
            <Button
                variant="ghost"
                size="icon"
                as-child
                :aria-label="`Ubah ${item.judul}`"
            >
                <Link :href="MaterialController.edit(item.id)">
                    <Pencil />
                </Link>
            </Button>
        </div>
    </div>
</template>
