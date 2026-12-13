<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AssignmentController from '@/actions/App/Http/Modules/Tugas/Controllers/AssignmentController';
import CourseController from '@/actions/App/Http/Modules/Course/Controllers/CourseController';
import AttachmentList from '@/components/AttachmentList.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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
import { Label } from '@/components/ui/label';
import { formatSize, showErrors } from '@/lib/format';
import { index } from '@/routes/course';
import type { AttachmentItem, LampiranConfig } from '@/types';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type { CourseSummary } from '@modules/Course/types';
import { fromLocalInput, toLocalInput } from '@modules/Tugas/Components/status';
import type {
    AssignmentDetail,
    CaraKumpul,
    CaraOption,
} from '@modules/Tugas/types';

const props = defineProps<{
    course: CourseSummary;
    section: { id: string; judul: string };
    /** null = tugas baru. */
    assignment: AssignmentDetail | null;
    caraOptions: CaraOption[];
    lampiran: LampiranConfig;
    maksNilai: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course, {
    title: props.assignment ? `Ubah ${props.assignment.judul}` : 'Tambah tugas',
    href: props.assignment
        ? AssignmentController.edit(props.assignment.id)
        : AssignmentController.create({
              course: props.course.id,
              section: props.section.id,
          }),
});

type Fields = {
    judul: string;
    instruksi: string;
    cara_kumpul: CaraKumpul;
    dibuka_pada: string;
    tenggat: string;
    boleh_terlambat: boolean;
    batas_terlambat: string;
    nilai_maks: number;
    jenis_file: string[];
    maks_file: string;
    terbit: boolean;
    berkas: File[];
};

const form = useForm<Fields>({
    judul: props.assignment?.judul ?? '',
    instruksi: props.assignment?.instruksi ?? '',
    cara_kumpul: props.assignment?.cara_kumpul ?? 'file',
    dibuka_pada: toLocalInput(props.assignment?.dibuka_pada ?? null),
    tenggat: toLocalInput(props.assignment?.tenggat ?? null),
    boleh_terlambat: props.assignment?.boleh_terlambat ?? false,
    batas_terlambat: toLocalInput(props.assignment?.batas_terlambat ?? null),
    nilai_maks: props.assignment?.nilai_maks ?? 100,
    jenis_file: props.assignment?.jenis_file ?? [],
    maks_file:
        props.assignment?.maks_file != null
            ? String(props.assignment.maks_file)
            : '',
    terbit: props.assignment?.terbit ?? false,
    berkas: [],
});

const acceptsFiles = computed(
    () => form.cara_kumpul === 'file' || form.cara_kumpul === 'keduanya',
);
const online = computed(() => form.cara_kumpul !== 'luring');

const accept = computed(() =>
    props.lampiran.ekstensi.map((e) => `.${e}`).join(','),
);
const fileInputKey = ref(0);

function onFiles(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.berkas = Array.from(input.files ?? []);
}

function toggleJenis(ext: string, checked: boolean): void {
    form.jenis_file = checked
        ? [...form.jenis_file, ext]
        : form.jenis_file.filter((e) => e !== ext);
}

const berkasErrors = computed(() =>
    Object.entries(form.errors)
        .filter(([key]) => key === 'berkas' || key.startsWith('berkas.'))
        .map(([, message]) => message),
);

const jenisErrors = computed(() =>
    Object.entries(form.errors)
        .filter(([key]) => key.startsWith('jenis_file'))
        .map(([, message]) => message),
);

function payload(data: Fields) {
    const bolehTerlambat = online.value && data.boleh_terlambat;

    return {
        judul: data.judul,
        instruksi: data.instruksi || null,
        cara_kumpul: data.cara_kumpul,
        dibuka_pada: fromLocalInput(data.dibuka_pada),
        tenggat: fromLocalInput(data.tenggat),
        boleh_terlambat: bolehTerlambat,
        batas_terlambat: bolehTerlambat
            ? fromLocalInput(data.batas_terlambat)
            : null,
        nilai_maks: data.nilai_maks,
        jenis_file: acceptsFiles.value ? data.jenis_file : [],
        maks_file: acceptsFiles.value && data.maks_file ? data.maks_file : null,
        terbit: data.terbit,
        ...(data.berkas.length ? { berkas: data.berkas } : {}),
    };
}

function submit(): void {
    if (props.assignment) {
        // Unggahan berkas butuh multipart: kirim POST dengan _method=PUT.
        form.transform((data) => ({ ...payload(data), _method: 'put' })).post(
            AssignmentController.update(props.assignment.id).url,
            {
                onSuccess: () => {
                    form.berkas = [];
                    fileInputKey.value++;
                },
            },
        );

        return;
    }

    form.transform((data) => payload(data)).post(
        AssignmentController.store({
            course: props.course.id,
            section: props.section.id,
        }).url,
    );
}

const removing = ref<AttachmentItem | null>(null);

function confirmRemove(): void {
    if (!removing.value || !props.assignment) {
        return;
    }

    router.delete(
        AssignmentController.destroyFile({
            assignment: props.assignment.id,
            attachment: removing.value.id,
        }).url,
        {
            preserveScroll: true,
            onError: showErrors,
            onFinish: () => (removing.value = null),
        },
    );
}

const deleting = ref(false);

function confirmDelete(): void {
    if (!props.assignment) {
        return;
    }

    router.delete(AssignmentController.destroy(props.assignment.id).url, {
        onError: showErrors,
        onFinish: () => (deleting.value = false),
    });
}
</script>

<template>
    <Head :title="assignment ? `Ubah ${assignment.judul}` : 'Tambah tugas'" />

    <div class="flex max-w-3xl flex-col gap-6 p-4">
        <Heading
            :title="assignment ? 'Ubah tugas' : 'Tambah tugas'"
            :description="`${course.nama} · ${section.judul}`"
        />

        <Card>
            <CardContent>
                <form class="grid gap-6" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label for="judul">Judul</Label>
                        <Input
                            id="judul"
                            v-model="form.judul"
                            required
                            maxlength="200"
                        />
                        <InputError :message="form.errors.judul" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="instruksi">Instruksi</Label>
                        <RichTextEditor
                            id="instruksi"
                            v-model="form.instruksi"
                            :invalid="!!form.errors.instruksi"
                        />
                        <InputError :message="form.errors.instruksi" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="berkas">Berkas pendukung (opsional)</Label>
                        <AttachmentList
                            v-if="assignment && assignment.lampiran.length"
                            :items="assignment.lampiran"
                            removable
                            @remove="(item) => (removing = item)"
                        />
                        <Input
                            id="berkas"
                            :key="fileInputKey"
                            type="file"
                            multiple
                            :accept="accept"
                            @change="onFiles"
                        />
                        <p class="text-xs text-muted-foreground">
                            Maks. {{ formatSize(lampiran.maks_kb * 1024) }} per
                            berkas, {{ lampiran.maks_per_unggah }} berkas sekali
                            unggah.
                        </p>
                        <InputError
                            v-for="(message, i) in berkasErrors"
                            :key="i"
                            :message="message"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label>Cara pengumpulan</Label>
                        <div
                            class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                            role="radiogroup"
                        >
                            <Button
                                v-for="option in caraOptions"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="
                                    form.cara_kumpul === option.value
                                "
                                :variant="
                                    form.cara_kumpul === option.value
                                        ? 'default'
                                        : 'outline'
                                "
                                class="h-auto py-2 whitespace-normal"
                                @click="form.cara_kumpul = option.value"
                            >
                                {{ option.label }}
                            </Button>
                        </div>
                        <InputError :message="form.errors.cara_kumpul" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="dibuka_pada"
                                >Dibuka pada (opsional)</Label
                            >
                            <Input
                                id="dibuka_pada"
                                v-model="form.dibuka_pada"
                                type="datetime-local"
                            />
                            <InputError :message="form.errors.dibuka_pada" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="tenggat">Tenggat (opsional)</Label>
                            <Input
                                id="tenggat"
                                v-model="form.tenggat"
                                type="datetime-local"
                            />
                            <InputError :message="form.errors.tenggat" />
                        </div>
                    </div>

                    <div v-if="online" class="grid gap-4 sm:grid-cols-2">
                        <div class="flex items-center gap-2">
                            <Checkbox
                                id="boleh_terlambat"
                                :model-value="form.boleh_terlambat"
                                @update:model-value="
                                    (v) => (form.boleh_terlambat = v === true)
                                "
                            />
                            <Label for="boleh_terlambat">
                                Boleh mengumpulkan terlambat
                            </Label>
                        </div>
                        <div v-if="form.boleh_terlambat" class="grid gap-2">
                            <Label for="batas_terlambat">
                                Batas terlambat (kosong = tanpa batas)
                            </Label>
                            <Input
                                id="batas_terlambat"
                                v-model="form.batas_terlambat"
                                type="datetime-local"
                            />
                            <InputError
                                :message="form.errors.batas_terlambat"
                            />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="nilai_maks">Nilai maksimum</Label>
                            <Input
                                id="nilai_maks"
                                v-model="form.nilai_maks"
                                type="number"
                                min="1"
                                :max="maksNilai"
                                step="1"
                                required
                            />
                            <InputError :message="form.errors.nilai_maks" />
                        </div>
                        <div v-if="acceptsFiles" class="grid gap-2">
                            <Label for="maks_file">
                                Jumlah berkas jawaban maks. (opsional)
                            </Label>
                            <Input
                                id="maks_file"
                                v-model="form.maks_file"
                                type="number"
                                min="1"
                                :max="lampiran.maks_per_unggah"
                                step="1"
                                :placeholder="String(lampiran.maks_per_unggah)"
                            />
                            <InputError :message="form.errors.maks_file" />
                        </div>
                    </div>

                    <div v-if="acceptsFiles" class="grid gap-2">
                        <Label>Jenis berkas jawaban (kosong = semua)</Label>
                        <div class="flex flex-wrap gap-x-4 gap-y-2">
                            <label
                                v-for="ext in lampiran.ekstensi"
                                :key="ext"
                                class="flex items-center gap-1.5 text-sm"
                            >
                                <Checkbox
                                    :model-value="form.jenis_file.includes(ext)"
                                    @update:model-value="
                                        (v) => toggleJenis(ext, v === true)
                                    "
                                />
                                .{{ ext }}
                            </label>
                        </div>
                        <InputError
                            v-for="(message, i) in jenisErrors"
                            :key="i"
                            :message="message"
                        />
                    </div>

                    <div class="flex items-center gap-2">
                        <Checkbox
                            id="terbit"
                            :model-value="form.terbit"
                            @update:model-value="
                                (v) => (form.terbit = v === true)
                            "
                        />
                        <Label for="terbit">Terbitkan (terlihat siswa)</Label>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Button type="submit" :disabled="form.processing">
                            Simpan
                        </Button>
                        <Button variant="secondary" as-child>
                            <Link
                                :href="
                                    assignment
                                        ? AssignmentController.show(
                                              assignment.id,
                                          )
                                        : CourseController.show(course.id)
                                "
                            >
                                Batal
                            </Link>
                        </Button>
                        <Button
                            v-if="assignment"
                            type="button"
                            variant="destructive"
                            class="ml-auto"
                            @click="deleting = true"
                        >
                            Hapus tugas
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <Dialog
            :open="removing !== null"
            @update:open="(open) => !open && (removing = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Lepas berkas?</DialogTitle>
                    <DialogDescription>
                        &ldquo;{{ removing?.nama_asli }}&rdquo; tidak lagi
                        tampil di tugas ini.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Batal</Button>
                    </DialogClose>
                    <Button variant="destructive" @click="confirmRemove">
                        Lepas
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="deleting">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Hapus tugas?</DialogTitle>
                    <DialogDescription>
                        Tugas beserta berkas dan semua jawaban siswa dihapus.
                        Tugas bisa dipulihkan dari tab Tugas terhapus.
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
