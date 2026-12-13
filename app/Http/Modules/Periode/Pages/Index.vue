<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Plus, RotateCcw, Star, Trash2 } from '@lucide/vue';
import { ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import TahunAjaranController from '@/actions/App/Http/Modules/Periode/Controllers/TahunAjaranController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/periode';
import type { Paginated, TahunAjaranRow } from '@modules/Periode/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tahun Ajaran', href: index() }],
    },
});

const props = defineProps<{
    items: Paginated<TahunAjaranRow>;
    filters: { status: string | null };
    can: { create: boolean; viewTrashed: boolean };
}>();

const status = ref(props.filters.status ?? 'active');

watch(status, () => {
    router.get(
        index(),
        { status: status.value === 'deleted' ? 'deleted' : undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
});

function pageLabel(label: string): string {
    return label
        .replace('&laquo;', '«')
        .replace('&raquo;', '»')
        .replace('Previous', 'Sebelumnya')
        .replace('Next', 'Berikutnya');
}

function showErrors(errors: Record<string, string>): void {
    Object.values(errors).forEach((message) => toast.error(message));
}

function formatDate(value: string): string {
    return new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        dateStyle: 'medium',
    });
}

function formatDateTime(value: string): string {
    return new Date(value).toLocaleString('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

function setDefault(item: TahunAjaranRow): void {
    router.patch(
        TahunAjaranController.setDefault(item.id).url,
        {},
        { preserveScroll: true, onError: showErrors },
    );
}

function restore(item: TahunAjaranRow): void {
    router.patch(
        TahunAjaranController.restore(item.id).url,
        {},
        { preserveScroll: true, onError: showErrors },
    );
}

const deleting = ref<TahunAjaranRow | null>(null);

function confirmDelete(): void {
    if (!deleting.value) {
        return;
    }

    router.delete(TahunAjaranController.destroy(deleting.value.id).url, {
        preserveScroll: true,
        onError: showErrors,
        onFinish: () => (deleting.value = null),
    });
}
</script>

<template>
    <Head title="Tahun Ajaran" />

    <div class="flex flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Tahun Ajaran"
                description="Kelola tahun ajaran dan tentukan default. Siswa selalu memakai tahun ajaran default."
            />
            <Button v-if="can.create" as-child>
                <Link :href="TahunAjaranController.create()">
                    <Plus />
                    Tambah tahun ajaran
                </Link>
            </Button>
        </div>

        <div v-if="can.viewTrashed" class="flex flex-wrap gap-2">
            <Select v-model="status">
                <SelectTrigger class="w-40" aria-label="Filter status">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="active">Aktif</SelectItem>
                    <SelectItem value="deleted">Terhapus</SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Nama</th>
                        <th class="px-4 py-3 font-medium">Mulai</th>
                        <th class="px-4 py-3 font-medium">Selesai</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in items.data"
                        :key="item.id"
                        class="border-t"
                    >
                        <td class="px-4 py-3 font-medium">{{ item.nama }}</td>
                        <td class="px-4 py-3">{{ formatDate(item.mulai) }}</td>
                        <td class="px-4 py-3">
                            {{ formatDate(item.selesai) }}
                        </td>
                        <td class="px-4 py-3">
                            <div
                                v-if="item.deleted_at"
                                class="flex flex-col gap-1"
                            >
                                <Badge variant="destructive" class="w-fit">
                                    Terhapus
                                </Badge>
                                <span class="text-xs text-muted-foreground">
                                    {{ formatDateTime(item.deleted_at) }}
                                </span>
                            </div>
                            <Badge v-else-if="item.is_default">Default</Badge>
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-1">
                                <Button
                                    v-if="item.can.setDefault"
                                    variant="ghost"
                                    size="sm"
                                    @click="setDefault(item)"
                                >
                                    <Star />
                                    Jadikan default
                                </Button>
                                <Button
                                    v-if="item.can.update"
                                    variant="ghost"
                                    size="icon"
                                    as-child
                                >
                                    <Link
                                        :href="
                                            TahunAjaranController.edit(item.id)
                                        "
                                        :aria-label="`Ubah ${item.nama}`"
                                    >
                                        <Pencil />
                                    </Link>
                                </Button>
                                <Button
                                    v-if="item.can.delete"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    :aria-label="`Hapus ${item.nama}`"
                                    @click="deleting = item"
                                >
                                    <Trash2 />
                                </Button>
                                <Button
                                    v-if="item.can.restore"
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="`Pulihkan ${item.nama}`"
                                    @click="restore(item)"
                                >
                                    <RotateCcw />
                                </Button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="items.data.length === 0">
                        <td
                            colspan="5"
                            class="px-4 py-8 text-center text-muted-foreground"
                        >
                            {{
                                filters.status === 'deleted'
                                    ? 'Tidak ada tahun ajaran terhapus.'
                                    : 'Belum ada tahun ajaran.'
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="items.total > 0"
            class="flex flex-wrap items-center justify-between gap-2 text-sm"
        >
            <p class="text-muted-foreground">
                Menampilkan {{ items.from }}–{{ items.to }} dari
                {{ items.total }} tahun ajaran
            </p>
            <div class="flex flex-wrap gap-1">
                <template v-for="(link, i) in items.links" :key="i">
                    <Button
                        v-if="link.url"
                        :variant="link.active ? 'default' : 'outline'"
                        size="sm"
                        as-child
                    >
                        <Link :href="link.url" preserve-scroll preserve-state>
                            {{ pageLabel(link.label) }}
                        </Link>
                    </Button>
                </template>
            </div>
        </div>

        <Dialog
            :open="deleting !== null"
            @update:open="(open) => !open && (deleting = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Hapus tahun ajaran?</DialogTitle>
                    <DialogDescription>
                        Tahun ajaran {{ deleting?.nama }} akan dihapus. Guru
                        atau admin yang sedang memakainya kembali ke tahun
                        ajaran default. Data tetap disimpan dan dapat dipulihkan
                        dari daftar &ldquo;Terhapus&rdquo;.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Batal</Button>
                    </DialogClose>
                    <Button variant="destructive" @click="confirmDelete">
                        Hapus
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
