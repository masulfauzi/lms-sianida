<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AssignmentController from '@/actions/App/Http/Modules/Tugas/Controllers/AssignmentController';
import GradingController from '@/actions/App/Http/Modules/Tugas/Controllers/GradingController';
import AttachmentList from '@/components/AttachmentList.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/format';
import { index } from '@/routes/course';
import Textarea from '@modules/Course/Components/Textarea.vue';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type { CourseSummary } from '@modules/Course/types';
import TrackingBadge from '@modules/Tugas/Components/TrackingBadge.vue';
import { formatNilai } from '@modules/Tugas/Components/status';
import type { AssignmentDetail, SubmissionDetail } from '@modules/Tugas/types';

const props = defineProps<{
    course: CourseSummary;
    section: { id: string; judul: string };
    assignment: AssignmentDetail;
    siswa: { id: string; name: string; email: string };
    submission: SubmissionDetail | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course, {
    title: `${props.assignment.judul} · ${props.siswa.name}`,
    href: GradingController.submission({
        assignment: props.assignment.id,
        siswa: props.siswa.id,
    }),
});

const params = { assignment: props.assignment.id, siswa: props.siswa.id };

const gradeForm = useForm({
    nilai: props.submission?.nilai ?? '',
    umpan_balik:
        props.submission?.status === 'dinilai'
            ? (props.submission.umpan_balik ?? '')
            : '',
});

function grade(): void {
    gradeForm.put(GradingController.grade(params).url, {
        preserveScroll: true,
    });
}

const returnForm = useForm({ umpan_balik: '' });

function returnForRevision(): void {
    returnForm.patch(GradingController.returnForRevision(params).url, {
        preserveScroll: true,
        onSuccess: () => returnForm.reset(),
    });
}

const canReturn =
    props.assignment.cara_kumpul !== 'luring' &&
    (props.submission?.status === 'dikumpulkan' ||
        props.submission?.status === 'dinilai');
</script>

<template>
    <Head :title="`${assignment.judul} · ${siswa.name}`" />

    <div class="flex max-w-4xl flex-col gap-6 p-4">
        <Heading
            :title="siswa.name"
            :description="`${siswa.email} · ${assignment.judul}`"
        />

        <Card>
            <CardHeader>
                <CardTitle class="flex flex-wrap items-center gap-2 text-base">
                    Jawaban
                    <TrackingBadge :status="submission?.tracking ?? 'belum'" />
                </CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col gap-4 text-sm">
                <p
                    v-if="assignment.cara_kumpul === 'luring'"
                    class="text-muted-foreground"
                >
                    Tugas luring: tidak ada unggahan, langsung beri nilai.
                </p>
                <p v-if="submission?.dikumpulkan_pada">
                    Dikumpulkan
                    {{ formatDateTime(submission.dikumpulkan_pada) }}
                    <span v-if="submission.terlambat" class="text-destructive">
                        (terlambat)
                    </span>
                </p>
                <p
                    v-if="submission?.jawaban_teks"
                    class="rounded-lg border p-3 whitespace-pre-line"
                >
                    {{ submission.jawaban_teks }}
                </p>
                <AttachmentList
                    v-if="submission?.lampiran.length"
                    :items="submission.lampiran"
                />
                <p
                    v-if="
                        assignment.cara_kumpul !== 'luring' &&
                        (!submission ||
                            (!submission.jawaban_teks &&
                                !submission.lampiran.length))
                    "
                    class="text-muted-foreground"
                >
                    Siswa belum mengisi jawaban.
                </p>
                <p
                    v-if="submission?.dinilai_pada"
                    class="text-xs text-muted-foreground"
                >
                    {{
                        submission.status === 'dikembalikan'
                            ? 'Dikembalikan'
                            : 'Dinilai'
                    }}
                    {{ formatDateTime(submission.dinilai_pada) }}
                    <template v-if="submission.dinilai_oleh">
                        oleh {{ submission.dinilai_oleh }}
                    </template>
                    <template v-if="submission.status === 'dinilai'">
                        · nilai {{ formatNilai(submission.nilai) }}
                    </template>
                </p>
                <p
                    v-if="
                        submission?.status === 'dikembalikan' &&
                        submission.umpan_balik
                    "
                    class="rounded-lg border p-3 whitespace-pre-line"
                >
                    {{ submission.umpan_balik }}
                </p>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Nilai</CardTitle>
            </CardHeader>
            <CardContent>
                <form class="grid gap-4" @submit.prevent="grade">
                    <div class="grid gap-2 sm:max-w-48">
                        <Label for="nilai">
                            Nilai (0–{{ assignment.nilai_maks }})
                        </Label>
                        <Input
                            id="nilai"
                            v-model="gradeForm.nilai"
                            type="number"
                            min="0"
                            :max="assignment.nilai_maks"
                            step="0.01"
                            required
                        />
                        <InputError :message="gradeForm.errors.nilai" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="umpan_balik">Umpan balik (opsional)</Label>
                        <Textarea
                            id="umpan_balik"
                            v-model="gradeForm.umpan_balik"
                            rows="4"
                            maxlength="5000"
                        />
                        <InputError :message="gradeForm.errors.umpan_balik" />
                    </div>
                    <div>
                        <Button type="submit" :disabled="gradeForm.processing">
                            Simpan nilai
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <Card v-if="canReturn">
            <CardHeader>
                <CardTitle class="text-base">Kembalikan untuk revisi</CardTitle>
            </CardHeader>
            <CardContent>
                <form class="grid gap-4" @submit.prevent="returnForRevision">
                    <div class="grid gap-2">
                        <Label for="komentar">Komentar untuk siswa</Label>
                        <Textarea
                            id="komentar"
                            v-model="returnForm.umpan_balik"
                            rows="3"
                            maxlength="5000"
                            required
                        />
                        <InputError :message="returnForm.errors.umpan_balik" />
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Nilai yang sudah ada dikosongkan. Siswa bisa mengubah
                        dan mengumpulkan ulang meskipun tenggat sudah lewat.
                    </p>
                    <div>
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="returnForm.processing"
                        >
                            Kembalikan
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <div class="flex flex-wrap gap-2">
            <Button variant="secondary" as-child>
                <Link :href="GradingController.tracking(assignment.id)">
                    Kembali ke pengumpulan
                </Link>
            </Button>
            <Button variant="ghost" as-child>
                <Link :href="AssignmentController.show(assignment.id)">
                    Lihat tugas
                </Link>
            </Button>
        </div>
    </div>
</template>
