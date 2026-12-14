<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Plus, Power, RotateCcw, Trash2 } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import UserController from '@/actions/App/Http/Modules/Pengguna/Controllers/UserController';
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
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/pengguna';
import type { Paginated, RoleOption, UserRow } from '@modules/Pengguna/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pengguna', href: index() }],
    },
});

const props = defineProps<{
    users: Paginated<UserRow>;
    filters: { search: string; role: string | null; status: string | null };
    roles: RoleOption[];
    can: { create: boolean; viewTrashed: boolean };
}>();

const search = ref(props.filters.search);
const role = ref(props.filters.role ?? 'all');
const status = ref(props.filters.status ?? 'all');

function applyFilters(): void {
    router.get(
        index(),
        {
            search: search.value || undefined,
            role: role.value === 'all' ? undefined : role.value,
            status: status.value === 'all' ? undefined : status.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(search, useDebounceFn(applyFilters, 300));
watch([role, status], applyFilters);

function roleLabel(value: string): string {
    return props.roles.find((r) => r.value === value)?.label ?? value;
}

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

function toggleStatus(user: UserRow): void {
    router.patch(
        UserController.updateStatus(user.id).url,
        { active: !user.active },
        { preserveScroll: true, onError: showErrors },
    );
}

function restore(user: UserRow): void {
    router.patch(
        UserController.restore(user.id).url,
        {},
        { preserveScroll: true, onError: showErrors },
    );
}

function formatDate(value: string): string {
    return new Date(value).toLocaleString('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

const deleting = ref<UserRow | null>(null);

function confirmDelete(): void {
    if (!deleting.value) {
        return;
    }

    router.delete(UserController.destroy(deleting.value.id).url, {
        preserveScroll: true,
        onError: showErrors,
        onFinish: () => (deleting.value = null),
    });
}
</script>

<template>
    <Head title="Pengguna" />

    <div class="flex flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Pengguna"
                description="Kelola akun dan peran admin, guru, serta siswa."
            />
            <Button v-if="can.create" as-child>
                <Link :href="UserController.create()">
                    <Plus />
                    Tambah pengguna
                </Link>
            </Button>
        </div>

        <div class="flex flex-wrap gap-2">
            <Input
                v-model="search"
                type="search"
                class="max-w-xs"
                placeholder="Cari nama atau email"
                aria-label="Cari pengguna"
            />
            <Select v-model="role">
                <SelectTrigger class="w-40" aria-label="Filter peran">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua peran</SelectItem>
                    <SelectItem
                        v-for="option in roles"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </SelectItem>
                    <SelectItem value="none">Tanpa peran</SelectItem>
                </SelectContent>
            </Select>
            <Select v-model="status">
                <SelectTrigger class="w-40" aria-label="Filter status">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua status</SelectItem>
                    <SelectItem value="active">Aktif</SelectItem>
                    <SelectItem value="inactive">Nonaktif</SelectItem>
                    <SelectItem v-if="can.viewTrashed" value="deleted">
                        Terhapus
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Nama</th>
                        <th class="px-4 py-3 font-medium">Email</th>
                        <th class="px-4 py-3 font-medium">Peran</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="user in users.data"
                        :key="user.id"
                        class="border-t"
                    >
                        <td class="px-4 py-3 font-medium">
                            {{ user.name }}
                            <span
                                v-if="user.is_self"
                                class="text-muted-foreground"
                            >
                                (Anda)
                            </span>
                            <span
                                v-if="user.sianida"
                                class="ml-1 rounded bg-sky-100 px-1.5 py-0.5 text-xs font-normal text-sky-800 dark:bg-sky-900/40 dark:text-sky-200"
                                :title="`Akun Sianida: ${user.username ?? '-'}`"
                            >
                                Sianida
                            </span>
                            <div
                                v-if="user.username"
                                class="text-xs font-normal text-muted-foreground"
                            >
                                @{{ user.username }}
                            </div>
                        </td>
                        <td class="px-4 py-3">{{ user.email }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="name in user.roles"
                                    :key="name"
                                    :variant="
                                        name === 'admin'
                                            ? 'default'
                                            : 'secondary'
                                    "
                                >
                                    {{ roleLabel(name) }}
                                </Badge>
                                <span
                                    v-if="user.roles.length === 0"
                                    class="text-muted-foreground"
                                >
                                    —
                                </span>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div
                                v-if="user.deleted_at"
                                class="flex flex-col gap-1"
                            >
                                <Badge variant="destructive" class="w-fit">
                                    Terhapus
                                </Badge>
                                <span class="text-xs text-muted-foreground">
                                    {{ formatDate(user.deleted_at) }}
                                </span>
                            </div>
                            <Badge
                                v-else
                                :variant="
                                    user.active ? 'outline' : 'destructive'
                                "
                            >
                                {{ user.active ? 'Aktif' : 'Nonaktif' }}
                            </Badge>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-1">
                                <Button
                                    v-if="user.can.update"
                                    variant="ghost"
                                    size="icon"
                                    as-child
                                >
                                    <Link
                                        :href="UserController.edit(user.id)"
                                        :aria-label="`Ubah ${user.name}`"
                                    >
                                        <Pencil />
                                    </Link>
                                </Button>
                                <Button
                                    v-if="user.can.updateStatus"
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="
                                        user.active
                                            ? `Nonaktifkan ${user.name}`
                                            : `Aktifkan ${user.name}`
                                    "
                                    @click="toggleStatus(user)"
                                >
                                    <Power />
                                </Button>
                                <Button
                                    v-if="user.can.delete"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    :aria-label="`Hapus ${user.name}`"
                                    @click="deleting = user"
                                >
                                    <Trash2 />
                                </Button>
                                <Button
                                    v-if="user.can.restore"
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="`Pulihkan ${user.name}`"
                                    @click="restore(user)"
                                >
                                    <RotateCcw />
                                </Button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="users.data.length === 0">
                        <td
                            colspan="5"
                            class="px-4 py-8 text-center text-muted-foreground"
                        >
                            Tidak ada pengguna yang cocok.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="users.total > 0"
            class="flex flex-wrap items-center justify-between gap-2 text-sm"
        >
            <p class="text-muted-foreground">
                Menampilkan {{ users.from }}–{{ users.to }} dari
                {{ users.total }} pengguna
            </p>
            <div class="flex flex-wrap gap-1">
                <template v-for="(link, i) in users.links" :key="i">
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
                    <DialogTitle>Hapus pengguna?</DialogTitle>
                    <DialogDescription>
                        Akun {{ deleting?.name }} ({{ deleting?.email }}) akan
                        dihapus dan langsung dikeluarkan dari semua sesi. Data
                        akun tetap disimpan dan dapat dipulihkan admin dari
                        daftar &ldquo;Terhapus&rdquo;.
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
