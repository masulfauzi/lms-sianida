<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Bell, CheckCheck } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { baca, bacaSemua, buka, index } from '@/routes/notifikasi';
import { edit as editPreferences } from '@/routes/notifikasi-pengaturan';
import type { NotificationItem } from '@/types';

type PaginationLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    notifikasi: {
        data: NotificationItem[];
        links: PaginationLink[];
        from: number | null;
        to: number | null;
        total: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Notifikasi', href: index() }],
    },
});

const hasUnread = computed(() => props.notifikasi.data.some((n) => !n.dibaca));

function pageLabel(label: string): string {
    return label
        .replace('&laquo;', '«')
        .replace('&raquo;', '»')
        .replace('Previous', 'Sebelumnya')
        .replace('Next', 'Berikutnya');
}

function markRead(item: NotificationItem): void {
    router.patch(baca(item.id).url, {}, { preserveScroll: true });
}

function markAll(): void {
    router.patch(bacaSemua().url, {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Notifikasi" />

    <div class="flex flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <Heading
                title="Notifikasi"
                description="Pemberitahuan tugas, materi, nilai, dan pengingat tenggat."
            />
            <div class="flex gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="editPreferences()">Pengaturan</Link>
                </Button>
                <Button
                    size="sm"
                    :disabled="
                        !hasUnread && $page.props.notifikasi?.belum_dibaca === 0
                    "
                    @click="markAll"
                >
                    <CheckCheck />
                    Tandai semua dibaca
                </Button>
            </div>
        </div>

        <div
            v-if="notifikasi.data.length === 0"
            class="flex flex-col items-center gap-2 rounded-xl border border-dashed p-10 text-center text-muted-foreground"
        >
            <Bell class="size-8 opacity-50" />
            <p>Belum ada notifikasi.</p>
        </div>

        <ul v-else class="divide-y rounded-xl border">
            <li
                v-for="item in notifikasi.data"
                :key="item.id"
                class="flex items-start gap-3 p-4"
                :class="item.dibaca ? '' : 'bg-muted/40'"
            >
                <span
                    class="mt-2 size-2 shrink-0 rounded-full"
                    :class="item.dibaca ? 'bg-transparent' : 'bg-primary'"
                    aria-hidden="true"
                />
                <div class="min-w-0 flex-1 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="buka(item.id).url"
                            class="hover:underline"
                            :class="item.dibaca ? '' : 'font-semibold'"
                        >
                            {{ item.judul }}
                        </Link>
                        <Badge variant="secondary">{{ item.label }}</Badge>
                        <span v-if="!item.dibaca" class="sr-only">
                            (belum dibaca)
                        </span>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ item.pesan }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ formatDateTime(item.waktu) }}
                    </p>
                </div>
                <Button
                    v-if="!item.dibaca"
                    variant="ghost"
                    size="sm"
                    @click="markRead(item)"
                >
                    Tandai dibaca
                </Button>
            </li>
        </ul>

        <div
            v-if="notifikasi.total > 0"
            class="flex flex-wrap items-center justify-between gap-2 text-sm"
        >
            <p class="text-muted-foreground">
                Menampilkan {{ notifikasi.from }}–{{ notifikasi.to }} dari
                {{ notifikasi.total }} notifikasi
            </p>
            <div class="flex flex-wrap gap-1">
                <template v-for="(link, i) in notifikasi.links" :key="i">
                    <Button
                        v-if="link.url"
                        :variant="link.active ? 'default' : 'outline'"
                        size="sm"
                        as-child
                    >
                        <Link :href="link.url" preserve-scroll>
                            {{ pageLabel(link.label) }}
                        </Link>
                    </Button>
                </template>
            </div>
        </div>
    </div>
</template>
