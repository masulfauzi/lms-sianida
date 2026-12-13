<script setup lang="ts">
/**
 * Penampil PDF berbasis pdf.js (pdfjs-dist). Dimuat malas lewat defineAsyncComponent (AttachmentPreview.vue)
 * sehingga pdf.js dan worker-nya hanya diunduh saat pratinjau dibuka. Satu halaman per kali (hemat memori di
 * ponsel), navigasi halaman, perbesar/perkecil, dan "pas lebar" (bawaan; ikut menyesuaikan saat ukuran layar
 * berubah). URL harus route terotorisasi di domain yang sama (cookie sesi ikut terkirim).
 */
import {
    ChevronLeft,
    ChevronRight,
    MoveHorizontal,
    ZoomIn,
    ZoomOut,
} from '@lucide/vue';
import type {
    PDFDocumentLoadingTask,
    PDFDocumentProxy,
    RenderTask,
} from 'pdfjs-dist';
import { onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

const props = defineProps<{ url: string; title: string }>();

const emit = defineEmits<{ error: [] }>();

const MIN_SCALE = 0.25;
const MAX_SCALE = 4;

const container = ref<HTMLDivElement | null>(null);
const canvas = ref<HTMLCanvasElement | null>(null);
const pdf = shallowRef<PDFDocumentProxy | null>(null);
const page = ref(1);
const pages = ref(0);
const scale = ref(1);
const fitWidth = ref(true);
const loading = ref(true);
const failed = ref(false);

let loadingTask: PDFDocumentLoadingTask | null = null;
let renderTask: RenderTask | null = null;
let resizeObserver: ResizeObserver | null = null;
let lastWidth = 0;

async function loadPdfJs(): Promise<typeof import('pdfjs-dist')> {
    const [pdfjs, worker] = await Promise.all([
        import('pdfjs-dist'),
        import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
    ]);

    if (!pdfjs.GlobalWorkerOptions.workerSrc) {
        pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
    }

    return pdfjs;
}

async function open(): Promise<void> {
    loading.value = true;
    failed.value = false;
    pdf.value = null;
    pages.value = 0;
    page.value = 1;

    try {
        const pdfjs = await loadPdfJs();

        await loadingTask?.destroy();
        loadingTask = pdfjs.getDocument({
            url: props.url,
            withCredentials: true,
        });
        pdf.value = await loadingTask.promise;
        pages.value = pdf.value.numPages;
        await render();
    } catch {
        failed.value = true;
        emit('error');
    } finally {
        loading.value = false;
    }
}

async function render(): Promise<void> {
    const doc = pdf.value;
    const target = canvas.value;

    if (!doc || !target || !container.value) {
        return;
    }

    renderTask?.cancel();

    const current = await doc.getPage(page.value);
    const base = current.getViewport({ scale: 1 });

    if (fitWidth.value) {
        // Sisakan ruang untuk padding container.
        const width = Math.max(container.value.clientWidth - 16, 100);
        scale.value = clamp(width / base.width);
    }

    const viewport = current.getViewport({ scale: scale.value });
    const ratio = window.devicePixelRatio || 1;

    target.width = Math.floor(viewport.width * ratio);
    target.height = Math.floor(viewport.height * ratio);
    target.style.width = `${Math.floor(viewport.width)}px`;
    target.style.height = `${Math.floor(viewport.height)}px`;

    const task = current.render({
        canvas: target,
        viewport,
        transform: ratio !== 1 ? [ratio, 0, 0, ratio, 0, 0] : undefined,
    });
    renderTask = task;

    try {
        await task.promise;
    } catch (error) {
        // Render dibatalkan karena halaman/zoom berganti: abaikan.
        if (
            (error as { name?: string }).name !== 'RenderingCancelledException'
        ) {
            throw error;
        }
    } finally {
        if (renderTask === task) {
            renderTask = null;
        }
    }
}

function clamp(value: number): number {
    return Math.min(MAX_SCALE, Math.max(MIN_SCALE, value));
}

function go(delta: number): void {
    const next = page.value + delta;

    if (next >= 1 && next <= pages.value) {
        page.value = next;
    }
}

function zoom(factor: number): void {
    fitWidth.value = false;
    scale.value = clamp(Math.round(scale.value * factor * 100) / 100);
    void render().catch(() => (failed.value = true));
}

function fit(): void {
    fitWidth.value = true;
    void render().catch(() => (failed.value = true));
}

watch(page, () => {
    void render().catch(() => (failed.value = true));
});

watch(
    () => props.url,
    () => void open(),
);

onMounted(() => {
    void open();

    if (container.value && 'ResizeObserver' in window) {
        resizeObserver = new ResizeObserver((entries) => {
            const width = entries[0]?.contentRect.width ?? 0;

            if (
                fitWidth.value &&
                pdf.value &&
                Math.abs(width - lastWidth) > 4
            ) {
                lastWidth = width;
                void render().catch(() => (failed.value = true));
            }
        });
        resizeObserver.observe(container.value);
    }
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    renderTask?.cancel();
    void loadingTask?.destroy();
});
</script>

<template>
    <div class="flex flex-col gap-2">
        <div
            class="flex flex-wrap items-center justify-between gap-2"
            role="toolbar"
            :aria-label="`Kontrol pratinjau ${title}`"
        >
            <div class="flex items-center gap-1">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Halaman sebelumnya"
                    :disabled="loading || page <= 1"
                    @click="go(-1)"
                >
                    <ChevronLeft />
                </Button>
                <span
                    class="min-w-20 text-center text-sm text-muted-foreground tabular-nums"
                    aria-live="polite"
                >
                    {{ pages ? `${page} / ${pages}` : '–' }}
                </span>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Halaman berikutnya"
                    :disabled="loading || page >= pages"
                    @click="go(1)"
                >
                    <ChevronRight />
                </Button>
            </div>
            <div class="flex items-center gap-1">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Perkecil"
                    :disabled="loading || scale <= MIN_SCALE"
                    @click="zoom(1 / 1.25)"
                >
                    <ZoomOut />
                </Button>
                <span
                    class="min-w-12 text-center text-sm text-muted-foreground tabular-nums"
                >
                    {{ Math.round(scale * 100) }}%
                </span>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Perbesar"
                    :disabled="loading || scale >= MAX_SCALE"
                    @click="zoom(1.25)"
                >
                    <ZoomIn />
                </Button>
                <Button
                    type="button"
                    :variant="fitWidth ? 'secondary' : 'outline'"
                    size="sm"
                    :disabled="loading"
                    @click="fit"
                >
                    <MoveHorizontal />
                    Pas lebar
                </Button>
            </div>
        </div>

        <div
            ref="container"
            class="relative max-h-[75vh] min-h-48 overflow-auto rounded-lg border bg-muted/40 p-2"
        >
            <div
                v-if="loading"
                class="absolute inset-0 flex items-center justify-center gap-2 text-sm text-muted-foreground"
            >
                <Spinner />
                Memuat pratinjau…
            </div>
            <p
                v-else-if="failed"
                class="py-8 text-center text-sm text-muted-foreground"
            >
                Pratinjau tidak dapat ditampilkan. Silakan unduh berkas aslinya.
            </p>
            <canvas
                v-show="!loading && !failed"
                ref="canvas"
                class="mx-auto block bg-white shadow-sm"
                :aria-label="`Halaman ${page} dari ${title}`"
                role="img"
            />
        </div>
    </div>
</template>
