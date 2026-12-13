<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell, CheckCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/format';
import { bacaSemua, buka, index, terbaru } from '@/routes/notifikasi';
import type { NotificationItem } from '@/types';

// Lonceng di header: jumlah belum dibaca dari prop bersama `notifikasi`; 10 terbaru dimuat saat dibuka.
const page = usePage();
const unread = computed(() => page.props.notifikasi?.belum_dibaca ?? 0);
const badge = computed(() =>
    unread.value > 99 ? '99+' : String(unread.value),
);

const items = ref<NotificationItem[]>([]);
const loading = ref(false);
const failed = ref(false);

async function load(): Promise<void> {
    loading.value = true;
    failed.value = false;

    try {
        const response = await fetch(terbaru().url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        const data = (await response.json()) as { items: NotificationItem[] };
        items.value = data.items;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

function onOpenChange(open: boolean): void {
    if (open) {
        void load();
    }
}

function markAll(): void {
    router.patch(
        bacaSemua().url,
        {},
        { preserveScroll: true, preserveState: true, onSuccess: () => load() },
    );
}
</script>

<template>
    <DropdownMenu v-if="page.props.notifikasi" @update:open="onOpenChange">
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="icon"
                class="relative"
                :aria-label="
                    unread > 0
                        ? `Notifikasi, ${unread} belum dibaca`
                        : 'Notifikasi'
                "
            >
                <Bell />
                <span
                    v-if="unread > 0"
                    class="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] leading-none font-semibold text-white"
                >
                    {{ badge }}
                </span>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-80 p-0 sm:w-96">
            <div class="flex items-center justify-between px-3 py-2">
                <DropdownMenuLabel class="p-0">Notifikasi</DropdownMenuLabel>
                <Button
                    v-if="unread > 0"
                    variant="ghost"
                    size="sm"
                    class="h-7 gap-1 px-2 text-xs"
                    @click.prevent="markAll"
                >
                    <CheckCheck class="size-3.5" />
                    Tandai semua dibaca
                </Button>
            </div>
            <DropdownMenuSeparator class="m-0" />

            <div class="max-h-96 overflow-y-auto">
                <div
                    v-if="loading && items.length === 0"
                    class="flex justify-center p-6"
                >
                    <Spinner />
                </div>
                <p
                    v-else-if="failed"
                    class="p-4 text-center text-sm text-destructive"
                >
                    Gagal memuat notifikasi.
                </p>
                <p
                    v-else-if="items.length === 0"
                    class="p-6 text-center text-sm text-muted-foreground"
                >
                    Belum ada notifikasi.
                </p>
                <DropdownMenuItem
                    v-for="item in items"
                    :key="item.id"
                    as-child
                    class="cursor-pointer rounded-none px-3 py-2"
                >
                    <Link
                        :href="buka(item.id).url"
                        class="flex w-full items-start gap-2"
                    >
                        <span
                            class="mt-1.5 size-2 shrink-0 rounded-full"
                            :class="
                                item.dibaca ? 'bg-transparent' : 'bg-primary'
                            "
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1 space-y-0.5">
                            <span
                                class="block text-sm"
                                :class="item.dibaca ? '' : 'font-semibold'"
                            >
                                {{ item.judul }}
                            </span>
                            <span
                                class="line-clamp-2 block text-xs text-muted-foreground"
                            >
                                {{ item.pesan }}
                            </span>
                            <span
                                class="block text-[11px] text-muted-foreground"
                            >
                                {{ formatDateTime(item.waktu) }}
                            </span>
                        </span>
                    </Link>
                </DropdownMenuItem>
            </div>

            <DropdownMenuSeparator class="m-0" />
            <DropdownMenuItem as-child class="justify-center rounded-none py-2">
                <Link :href="index().url" class="text-sm font-medium">
                    Lihat semua
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
