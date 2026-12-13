<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { BarChart3, Pencil, Undo2, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import AssignmentController from '@/actions/App/Http/Modules/Tugas/Controllers/AssignmentController';
import GradingController from '@/actions/App/Http/Modules/Tugas/Controllers/GradingController';
import SubmissionController from '@/actions/App/Http/Modules/Tugas/Controllers/SubmissionController';
import AttachmentList from '@/components/AttachmentList.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import RichTextContent from '@/components/RichTextContent.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime, formatSize } from '@/lib/format';
import { index } from '@/routes/course';
import Textarea from '@modules/Course/Components/Textarea.vue';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type { CourseSummary } from '@modules/Course/types';
import TrackingBadge from '@modules/Tugas/Components/TrackingBadge.vue';
import { formatNilai, trackingLabel } from '@modules/Tugas/Components/status';
import type {
    AssignmentDetail,
    SubmissionDetail,
    TrackingCounts,
    TrackingStatus,
} from '@modules/Tugas/types';

const props = defineProps<{
    course: CourseSummary;
    section: { id: string; judul: string };
    assignment: AssignmentDetail;
    /** Hanya untuk siswa anggota: jawabannya sendiri (null bila belum ada). */
    submission: SubmissionDetail | null;
    /** Hanya untuk guru/admin yang boleh menilai. */
    counts: TrackingCounts | null;
    now: string;
    can: {
        update: boolean;
        grade: boolean;
        submit: boolean;
        edit_jawaban: boolean;
        siswa: boolean;
    };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course, {
    title: props.assignment.judul,
    href: AssignmentController.show(props.assignment.id),
});

const acceptsFiles = computed(
    () =>
        props.assignment.cara_kumpul === 'file' ||
        props.assignment.cara_kumpul === 'keduanya',
);
const acceptsText = computed(
    () =>
        props.assignment.cara_kumpul === 'teks' ||
        props.assignment.cara_kumpul === 'keduanya',
);
const lewatTenggat = computed(
    () =>
        props.assignment.tenggat !== null &&
        new Date(props.assignment.tenggat) < new Date(props.now),
);

const form = useForm<{
    jawaban_teks: string;
    berkas: File[];
    hapus_berkas: string[];
    kumpul: boolean;
}>({
    jawaban_teks: props.submission?.jawaban_teks ?? '',
    berkas: [],
    hapus_berkas: [],
    kumpul: false,
});

const fileInputKey = ref(0);
const accept = computed(() =>
    props.assignment.ekstensi.map((e) => `.${e}`).join(','),
);
const keptFiles = computed(() =>
    (props.submission?.lampiran ?? []).filter(
        (f) => !form.hapus_berkas.includes(f.id),
    ),
);

function onFiles(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.berkas = Array.from(input.files ?? []);
}

const fileErrors = computed(() =>
    Object.entries(form.errors)
        .filter(([key]) => key === 'berkas' || key.startsWith('berkas.'))
        .map(([, message]) => message),
);

function save(kumpul: boolean): void {
    form.kumpul = kumpul;
    form.transform((data) => ({
        kumpul: data.kumpul,
        ...(acceptsText.value ? { jawaban_teks: data.jawaban_teks } : {}),
        ...(acceptsFiles.value
            ? { berkas: data.berkas, hapus_berkas: data.hapus_berkas }
            : {}),
    })).post(SubmissionController.save(props.assignment.id).url, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            form.berkas = [];
            form.hapus_berkas = [];
            fileInputKey.value++;
        },
    });
}

/** Pesan umum dari server (kunci `jawaban`: tenggat, status, isi kosong). */
const generalError = computed(
    () => (form.errors as Record<string, string | undefined>).jawaban,
);

const status = computed<TrackingStatus>(
    () => props.submission?.tracking ?? 'belum',
);
const sudahDikumpulkan = computed(
    () => props.submission?.status === 'dikumpulkan',
);

const countItems = computed(() =>
    props.counts
        ? (
              [
                  'belum',
                  'dikumpulkan',
                  'terlambat',
                  'dikembalikan',
                  'dinilai',
              ] as TrackingStatus[]
          ).map((key) => ({
              label: trackingLabel[key],
              value: props.counts?.[key] ?? 0,
          }))
        : [],
);
</script>

<template>
    <Head :title="assignment.judul" />

    <div class="flex max-w-4xl flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-col gap-2">
                <Heading
                    :title="assignment.judul"
                    :description="`${section.judul} · Tugas · ${assignment.cara_kumpul_label}`"
                />
                <div v-if="!assignment.terbit" class="-mt-4">
                    <Badge variant="secondary">
                        Draf (belum terlihat siswa)
                    </Badge>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button v-if="can.grade" variant="outline" as-child>
                    <Link :href="GradingController.tracking(assignment.id)">
                        <BarChart3 />
                        Pengumpulan &amp; nilai
                    </Link>
                </Button>
                <Button v-if="can.update" variant="outline" as-child>
                    <Link :href="AssignmentController.edit(assignment.id)">
                        <Pencil />
                        Ubah
                    </Link>
                </Button>
            </div>
        </div>

        <Card>
            <CardContent class="flex flex-col gap-6">
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    <div v-if="assignment.dibuka_pada" class="flex gap-2">
                        <dt class="text-muted-foreground">Dibuka</dt>
                        <dd>{{ formatDateTime(assignment.dibuka_pada) }}</dd>
                    </div>
                    <div class="flex gap-2">
                        <dt class="text-muted-foreground">Tenggat</dt>
                        <dd :class="{ 'text-destructive': lewatTenggat }">
                            {{
                                assignment.tenggat
                                    ? formatDateTime(assignment.tenggat)
                                    : 'Tanpa tenggat'
                            }}
                        </dd>
                    </div>
                    <div
                        v-if="
                            assignment.boleh_terlambat &&
                            assignment.cara_kumpul !== 'luring'
                        "
                        class="flex gap-2"
                    >
                        <dt class="text-muted-foreground">Terlambat sampai</dt>
                        <dd>
                            {{
                                assignment.batas_terlambat
                                    ? formatDateTime(assignment.batas_terlambat)
                                    : 'tanpa batas'
                            }}
                        </dd>
                    </div>
                    <div class="flex gap-2">
                        <dt class="text-muted-foreground">Nilai maks.</dt>
                        <dd>{{ assignment.nilai_maks }}</dd>
                    </div>
                    <div v-if="acceptsFiles" class="flex gap-2 sm:col-span-2">
                        <dt class="text-muted-foreground">Berkas jawaban</dt>
                        <dd>
                            maks. {{ assignment.maks_berkas }} berkas ·
                            {{ assignment.ekstensi.join(', ') }}
                        </dd>
                    </div>
                </dl>

                <RichTextContent
                    v-if="assignment.instruksi"
                    :html="assignment.instruksi"
                />
                <AttachmentList
                    v-if="assignment.lampiran.length"
                    :items="assignment.lampiran"
                />
            </CardContent>
        </Card>

        <Card v-if="counts">
            <CardHeader>
                <CardTitle class="text-base">
                    Pengumpulan ({{ counts.siswa }} siswa)
                </CardTitle>
            </CardHeader>
            <CardContent class="flex flex-wrap gap-4 text-sm">
                <div
                    v-for="item in countItems"
                    :key="item.label"
                    class="flex flex-col"
                >
                    <span class="text-muted-foreground">{{ item.label }}</span>
                    <span class="text-xl font-semibold">{{ item.value }}</span>
                </div>
            </CardContent>
        </Card>

        <Card v-if="can.siswa">
            <CardHeader>
                <CardTitle class="flex flex-wrap items-center gap-2 text-base">
                    Jawaban saya
                    <TrackingBadge
                        v-if="assignment.cara_kumpul !== 'luring'"
                        :status="status"
                    />
                </CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col gap-4">
                <p
                    v-if="assignment.cara_kumpul === 'luring'"
                    class="text-sm text-muted-foreground"
                >
                    Tugas luring: dikerjakan/dikumpulkan di kelas. Nilai tampil
                    di sini setelah guru menilai.
                </p>

                <div
                    v-if="submission?.status === 'dinilai'"
                    class="flex flex-col gap-2 rounded-lg border p-4"
                >
                    <div class="text-sm text-muted-foreground">Nilai</div>
                    <div class="text-3xl font-semibold">
                        {{ formatNilai(submission.nilai) }}
                        <span class="text-base text-muted-foreground">
                            / {{ assignment.nilai_maks }}
                        </span>
                    </div>
                    <p
                        v-if="submission.umpan_balik"
                        class="text-sm whitespace-pre-line"
                    >
                        {{ submission.umpan_balik }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Dinilai {{ formatDateTime(submission.dinilai_pada) }}
                    </p>
                </div>

                <div
                    v-if="submission?.status === 'dikembalikan'"
                    class="flex flex-col gap-1 rounded-lg border border-amber-500/50 bg-amber-500/5 p-4 text-sm"
                >
                    <div class="flex items-center gap-2 font-medium">
                        <Undo2 class="size-4" /> Dikembalikan untuk revisi
                    </div>
                    <p class="whitespace-pre-line">
                        {{ submission.umpan_balik }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Perbaiki jawaban lalu kumpulkan ulang.
                    </p>
                </div>

                <p
                    v-if="submission?.dikumpulkan_pada"
                    class="text-sm text-muted-foreground"
                >
                    Dikumpulkan
                    {{ formatDateTime(submission.dikumpulkan_pada) }}
                    <span v-if="submission.terlambat" class="text-destructive">
                        (terlambat)
                    </span>
                </p>

                <template v-if="!can.edit_jawaban && submission">
                    <p
                        v-if="submission.jawaban_teks"
                        class="rounded-lg border p-3 text-sm whitespace-pre-line"
                    >
                        {{ submission.jawaban_teks }}
                    </p>
                    <AttachmentList
                        v-if="submission.lampiran.length"
                        :items="submission.lampiran"
                    />
                </template>

                <p
                    v-if="
                        !can.edit_jawaban &&
                        can.submit &&
                        submission?.status !== 'dinilai'
                    "
                    class="text-sm text-muted-foreground"
                >
                    Batas waktu pengumpulan sudah lewat; jawaban tidak bisa
                    diubah lagi.
                </p>

                <form
                    v-if="can.edit_jawaban"
                    class="flex flex-col gap-4"
                    @submit.prevent="save(true)"
                >
                    <div v-if="acceptsText" class="grid gap-2">
                        <Label for="jawaban_teks">Jawaban</Label>
                        <Textarea
                            id="jawaban_teks"
                            v-model="form.jawaban_teks"
                            rows="8"
                            maxlength="50000"
                        />
                        <InputError :message="form.errors.jawaban_teks" />
                    </div>

                    <div v-if="acceptsFiles" class="grid gap-2">
                        <Label for="berkas">Berkas jawaban</Label>
                        <ul v-if="keptFiles.length" class="flex flex-col gap-2">
                            <li
                                v-for="file in keptFiles"
                                :key="file.id"
                                class="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm"
                            >
                                <a
                                    :href="file.url"
                                    class="min-w-0 flex-1 truncate hover:underline"
                                    :target="file.inline ? '_blank' : undefined"
                                    rel="noopener"
                                >
                                    {{ file.nama_asli }}
                                </a>
                                <span class="text-xs text-muted-foreground">
                                    {{ formatSize(file.ukuran) }}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    :aria-label="`Lepas ${file.nama_asli}`"
                                    @click="form.hapus_berkas.push(file.id)"
                                >
                                    <X />
                                </Button>
                            </li>
                        </ul>
                        <Input
                            id="berkas"
                            :key="fileInputKey"
                            type="file"
                            multiple
                            :accept="accept"
                            @change="onFiles"
                        />
                        <p class="text-xs text-muted-foreground">
                            Maks. {{ assignment.maks_berkas }} berkas. Jenis:
                            {{ assignment.ekstensi.join(', ') }}.
                            <template v-if="form.hapus_berkas.length">
                                {{ form.hapus_berkas.length }} berkas akan
                                dilepas saat disimpan.
                            </template>
                        </p>
                        <InputError
                            v-for="(message, i) in fileErrors"
                            :key="i"
                            :message="message"
                        />
                    </div>

                    <InputError :message="generalError" />

                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" :disabled="form.processing">
                            {{
                                submission && submission.status !== 'belum'
                                    ? 'Kumpulkan ulang'
                                    : 'Kumpulkan'
                            }}
                        </Button>
                        <Button
                            v-if="!sudahDikumpulkan"
                            type="button"
                            variant="outline"
                            :disabled="form.processing"
                            @click="save(false)"
                        >
                            Simpan draf
                        </Button>
                    </div>
                    <p
                        v-if="
                            assignment.ditutup_pada &&
                            submission?.status !== 'dikembalikan'
                        "
                        class="text-xs text-muted-foreground"
                    >
                        Jawaban bisa diubah sampai
                        {{ formatDateTime(assignment.ditutup_pada) }}
                        <template v-if="lewatTenggat">
                            (pengumpulan sekarang tercatat terlambat)
                        </template>
                        selama belum dinilai.
                    </p>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
