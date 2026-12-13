<script setup lang="ts">
/**
 * Pratinjau satu lampiran (Tahap E): `menunggu` (spinner + polling ringan, lalu tombol periksa lagi),
 * `gagal` (alasan), `siap` (penampil pdf.js, dimuat malas). Tombol unduh berkas asli selalu ada.
 */
import { AlertCircle, Download, RefreshCw } from '@lucide/vue';
import { defineAsyncComponent, h, onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import type { AttachmentItem, AttachmentPreviewState } from '@/types';

const props = defineProps<{ item: AttachmentItem }>();

// pdf.js hanya diunduh saat pratinjau benar-benar dibuka (chunk terpisah).
const PdfViewer = defineAsyncComponent({
    loader: () => import('@/components/PdfViewer.vue'),
    loadingComponent: {
        render: () => h(Skeleton, { class: 'h-64 w-full' }),
    },
    delay: 0,
});

/** Polling tiap 5 detik, paling lama ±2 menit; setelah itu pengguna menekan "Periksa lagi". */
const POLL_MS = 5000;
const MAX_POLLS = 24;

const state = ref<AttachmentPreviewState | null>(props.item.pratinjau);
const checking = ref(false);
const polls = ref(0);
let timer: ReturnType<typeof setTimeout> | null = null;

async function check(): Promise<void> {
    if (!state.value) {
        return;
    }

    checking.value = true;

    try {
        const response = await fetch(state.value.status_url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (response.ok) {
            const data = (await response.json()) as {
                pratinjau: AttachmentPreviewState | null;
            };
            state.value = data.pratinjau;
        }
    } catch {
        // Jaringan putus: biarkan pengguna menekan "Periksa lagi".
    } finally {
        checking.value = false;
    }
}

function schedule(): void {
    stop();

    if (state.value?.status !== 'menunggu' || polls.value >= MAX_POLLS) {
        return;
    }

    timer = setTimeout(async () => {
        polls.value++;
        await check();
        schedule();
    }, POLL_MS);
}

function stop(): void {
    if (timer) {
        clearTimeout(timer);
        timer = null;
    }
}

async function retry(): Promise<void> {
    polls.value = 0;
    await check();
    schedule();
}

onMounted(schedule);
onBeforeUnmount(stop);
</script>

<template>
    <div class="flex flex-col gap-3">
        <div
            v-if="!state || state.status === 'menunggu'"
            class="flex flex-col items-center gap-3 rounded-lg border border-dashed px-4 py-8 text-center"
        >
            <div class="flex items-center gap-2 text-sm">
                <Spinner />
                Pratinjau sedang dibuat
            </div>
            <p class="text-xs text-muted-foreground">
                Biasanya hanya beberapa detik. Sementara itu berkas aslinya
                tetap bisa diunduh.
            </p>
            <Button
                v-if="polls >= MAX_POLLS"
                type="button"
                variant="outline"
                size="sm"
                :disabled="checking"
                @click="retry"
            >
                <RefreshCw :class="{ 'animate-spin': checking }" />
                Periksa lagi
            </Button>
        </div>

        <div
            v-else-if="state.status === 'gagal'"
            class="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/5 px-4 py-3 text-sm"
            role="alert"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0 text-destructive" />
            <div class="flex flex-col gap-1">
                <span class="font-medium">Pratinjau tidak tersedia.</span>
                <span v-if="state.pesan" class="text-muted-foreground">
                    {{ state.pesan }}
                </span>
                <span class="text-muted-foreground">
                    Silakan unduh berkas aslinya.
                </span>
            </div>
        </div>

        <PdfViewer
            v-else-if="state.url"
            :url="state.url"
            :title="item.nama_asli"
        />

        <div>
            <Button variant="outline" size="sm" as-child>
                <a :href="item.url" download>
                    <Download />
                    Unduh berkas asli
                </a>
            </Button>
        </div>
    </div>
</template>
