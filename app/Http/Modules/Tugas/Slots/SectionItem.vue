<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ClipboardList,
    Eye,
    EyeOff,
    Pencil,
} from '@lucide/vue';
import AssignmentController from '@/actions/App/Http/Modules/Tugas/Controllers/AssignmentController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, showErrors } from '@/lib/format';
import TrackingBadge from '@modules/Tugas/Components/TrackingBadge.vue';
import { formatNilai } from '@modules/Tugas/Components/status';
import type { AssignmentSectionItem } from '@modules/Tugas/types';

/**
 * Satu tugas di daftar isi section halaman course (dirender lewat ModuleSlot "SectionItem").
 * `first`/`last` dihitung Course dari gabungan semua item section (materi dan tugas).
 */
const props = defineProps<{
    item: AssignmentSectionItem;
    courseId: string;
    sectionId: string;
    first: boolean;
    last: boolean;
}>();

function move(arah: 'naik' | 'turun'): void {
    router.patch(
        AssignmentController.move(props.item.id).url,
        { arah },
        { preserveScroll: true, onError: showErrors },
    );
}

function togglePublish(): void {
    router.patch(
        AssignmentController.setPublished(props.item.id).url,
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
        <ClipboardList class="size-5 shrink-0 text-muted-foreground" />
        <div class="flex min-w-0 flex-1 flex-col">
            <Link
                :href="AssignmentController.show(item.id)"
                class="truncate font-medium hover:underline"
            >
                {{ item.judul }}
            </Link>
            <span class="text-xs text-muted-foreground">
                Tugas · {{ item.cara_kumpul_label }}
                <template v-if="item.tenggat">
                    · tenggat {{ formatDateTime(item.tenggat) }}
                </template>
            </span>
        </div>

        <Badge v-if="!item.terbit" variant="secondary">Draf</Badge>
        <Badge
            v-if="
                item.kelola &&
                item.dibuka_pada &&
                new Date(item.dibuka_pada) > new Date()
            "
            variant="outline"
        >
            Dibuka {{ formatDateTime(item.dibuka_pada) }}
        </Badge>

        <template v-if="item.status">
            <span v-if="item.status === 'dinilai'" class="text-sm font-medium">
                {{ formatNilai(item.nilai) }} / {{ item.nilai_maks }}
            </span>
            <TrackingBadge
                v-else-if="item.cara_kumpul !== 'luring'"
                :status="item.status"
            />
        </template>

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
                <Link :href="AssignmentController.edit(item.id)">
                    <Pencil />
                </Link>
            </Button>
        </div>
    </div>
</template>
