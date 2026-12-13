<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BarChart3,
    CheckCircle2,
    Circle,
    ExternalLink,
    Pencil,
} from '@lucide/vue';
import MaterialController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialController';
import MaterialTrackingController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialTrackingController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { index } from '@/routes/course';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type { CourseSummary } from '@modules/Course/types';
import AttachmentList from '@modules/Materi/Components/AttachmentList.vue';
import RichTextContent from '@modules/Materi/Components/RichTextContent.vue';
import { formatDateTime, showErrors } from '@modules/Materi/Components/format';
import type { MaterialDetail } from '@modules/Materi/types';

const props = defineProps<{
    course: CourseSummary;
    section: { id: string; judul: string };
    material: MaterialDetail;
    /** Hanya untuk siswa anggota: catatan buka/selesai miliknya. */
    progress: { pertama_dibuka: string; selesai_pada: string | null } | null;
    can: {
        update: boolean;
        delete: boolean;
        tracking: boolean;
        complete: boolean;
    };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course, {
    title: props.material.judul,
    href: MaterialController.show(props.material.id),
});

function toggleComplete(): void {
    router.patch(
        MaterialController.complete(props.material.id).url,
        { aktif: !props.progress?.selesai_pada },
        { preserveScroll: true, onError: showErrors },
    );
}
</script>

<template>
    <Head :title="material.judul" />

    <div class="flex max-w-4xl flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-col gap-2">
                <Heading
                    :title="material.judul"
                    :description="`${section.judul} · ${material.jenis_label}`"
                />
                <div v-if="!material.terbit" class="-mt-4">
                    <Badge variant="secondary"
                        >Draf (belum terlihat siswa)</Badge
                    >
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button v-if="can.tracking" variant="outline" as-child>
                    <Link
                        :href="MaterialTrackingController.material(material.id)"
                    >
                        <BarChart3 />
                        Tracking
                    </Link>
                </Button>
                <Button v-if="can.update" variant="outline" as-child>
                    <Link :href="MaterialController.edit(material.id)">
                        <Pencil />
                        Ubah
                    </Link>
                </Button>
            </div>
        </div>

        <Card>
            <CardContent class="flex flex-col gap-6">
                <div
                    v-if="material.jenis === 'video' && material.embed_url"
                    class="aspect-video w-full overflow-hidden rounded-lg border bg-black"
                >
                    <iframe
                        :src="material.embed_url"
                        :title="material.judul"
                        class="size-full"
                        loading="lazy"
                        referrerpolicy="strict-origin-when-cross-origin"
                        sandbox="allow-scripts allow-same-origin allow-presentation allow-popups"
                        allow="fullscreen; picture-in-picture; encrypted-media"
                        allowfullscreen
                    />
                </div>

                <div v-if="material.jenis === 'tautan' && material.url">
                    <Button as-child>
                        <a
                            :href="material.url"
                            target="_blank"
                            rel="noopener noreferrer nofollow"
                        >
                            <ExternalLink />
                            Buka tautan
                        </a>
                    </Button>
                    <p class="mt-2 text-xs break-all text-muted-foreground">
                        {{ material.url }}
                    </p>
                </div>

                <RichTextContent v-if="material.isi" :html="material.isi" />

                <AttachmentList
                    v-if="material.lampiran.length"
                    :items="material.lampiran"
                />

                <p
                    v-if="
                        !material.isi &&
                        !material.lampiran.length &&
                        material.jenis === 'teks'
                    "
                    class="text-sm text-muted-foreground"
                >
                    Materi ini belum berisi.
                </p>
            </CardContent>
        </Card>

        <Card v-if="can.complete && progress">
            <CardContent
                class="flex flex-wrap items-center justify-between gap-4"
            >
                <div class="flex items-center gap-2 text-sm">
                    <CheckCircle2
                        v-if="progress.selesai_pada"
                        class="size-5 text-green-700 dark:text-green-400"
                    />
                    <Circle v-else class="size-5 text-muted-foreground" />
                    <span v-if="progress.selesai_pada">
                        Selesai {{ formatDateTime(progress.selesai_pada) }}
                    </span>
                    <span v-else>
                        Pertama dibuka
                        {{ formatDateTime(progress.pertama_dibuka) }}
                    </span>
                </div>
                <Button
                    :variant="progress.selesai_pada ? 'outline' : 'default'"
                    @click="toggleComplete"
                >
                    {{
                        progress.selesai_pada
                            ? 'Batalkan tanda selesai'
                            : 'Tandai selesai'
                    }}
                </Button>
            </CardContent>
        </Card>
    </div>
</template>
