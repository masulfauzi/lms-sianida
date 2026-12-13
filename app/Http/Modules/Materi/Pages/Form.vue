<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import MaterialAttachmentController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialAttachmentController';
import MaterialController from '@/actions/App/Http/Modules/Materi/Controllers/MaterialController';
import CourseController from '@/actions/App/Http/Modules/Course/Controllers/CourseController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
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
import { index } from '@/routes/course';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type { CourseSummary } from '@modules/Course/types';
import AttachmentList from '@modules/Materi/Components/AttachmentList.vue';
import MaterialIcon from '@modules/Materi/Components/MaterialIcon.vue';
import RichTextEditor from '@modules/Materi/Components/RichTextEditor.vue';
import { formatSize, showErrors } from '@modules/Materi/Components/format';
import type {
    AttachmentItem,
    JenisOption,
    LampiranConfig,
    MaterialDetail,
    MaterialType,
} from '@modules/Materi/types';

const props = defineProps<{
    course: CourseSummary;
    section: { id: string; judul: string };
    /** null = materi baru. */
    material: MaterialDetail | null;
    jenisOptions: JenisOption[];
    lampiran: LampiranConfig;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course, {
    title: props.material ? `Ubah ${props.material.judul}` : 'Tambah materi',
    href: props.material
        ? MaterialController.edit(props.material.id)
        : MaterialController.create({
              course: props.course.id,
              section: props.section.id,
          }),
});

const form = useForm<{
    judul: string;
    jenis: MaterialType;
    isi: string;
    url: string;
    terbit: boolean;
    berkas: File[];
}>({
    judul: props.material?.judul ?? '',
    jenis: props.material?.jenis ?? 'teks',
    isi: props.material?.isi ?? '',
    url: props.material?.url ?? '',
    terbit: props.material?.terbit ?? false,
    berkas: [],
});

const urlPlaceholder = computed(() =>
    form.jenis === 'video'
        ? 'https://www.youtube.com/watch?v=...'
        : 'https://...',
);

const accept = computed(() =>
    props.lampiran.ekstensi.map((e) => `.${e}`).join(','),
);
/** Ganti key untuk mengosongkan input berkas sesudah tersimpan. */
const fileInputKey = ref(0);

function onFiles(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.berkas = Array.from(input.files ?? []);
}

const berkasErrors = computed(() =>
    Object.entries(form.errors)
        .filter(([key]) => key === 'berkas' || key.startsWith('berkas.'))
        .map(([, message]) => message),
);

function submit(): void {
    if (props.material) {
        // Unggahan berkas butuh multipart: kirim POST dengan _method=PUT.
        form.transform((data) => ({
            judul: data.judul,
            isi: data.isi || null,
            url: ['tautan', 'video'].includes(data.jenis) ? data.url : null,
            terbit: data.terbit,
            ...(data.jenis === 'file' && data.berkas.length
                ? { berkas: data.berkas }
                : {}),
            _method: 'put',
        })).post(MaterialController.update(props.material.id).url, {
            onSuccess: () => {
                form.berkas = [];
                fileInputKey.value++;
            },
        });

        return;
    }

    form.transform((data) => ({
        judul: data.judul,
        jenis: data.jenis,
        isi: data.isi || null,
        url: ['tautan', 'video'].includes(data.jenis) ? data.url : null,
        terbit: data.terbit,
        ...(data.jenis === 'file' ? { berkas: data.berkas } : {}),
    })).post(
        MaterialController.store({
            course: props.course.id,
            section: props.section.id,
        }).url,
    );
}

const removing = ref<AttachmentItem | null>(null);

function confirmRemove(): void {
    if (!removing.value || !props.material) {
        return;
    }

    router.delete(
        MaterialAttachmentController.destroy({
            material: props.material.id,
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
    if (!props.material) {
        return;
    }

    router.delete(MaterialController.destroy(props.material.id).url, {
        onError: showErrors,
        onFinish: () => (deleting.value = false),
    });
}
</script>

<template>
    <Head :title="material ? `Ubah ${material.judul}` : 'Tambah materi'" />

    <div class="flex max-w-3xl flex-col gap-6 p-4">
        <Heading
            :title="material ? 'Ubah materi' : 'Tambah materi'"
            :description="`${course.nama} · ${section.judul}`"
        />

        <Card>
            <CardContent>
                <form class="grid gap-6" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label>Jenis materi</Label>
                        <div
                            v-if="!material"
                            class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                            role="radiogroup"
                        >
                            <Button
                                v-for="option in jenisOptions"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="form.jenis === option.value"
                                :variant="
                                    form.jenis === option.value
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="form.jenis = option.value"
                            >
                                <MaterialIcon :jenis="option.value" />
                                {{ option.label }}
                            </Button>
                        </div>
                        <p v-else class="flex items-center gap-2 text-sm">
                            <MaterialIcon
                                :jenis="material.jenis"
                                class="size-4"
                            />
                            {{ material.jenis_label }}
                            <span class="text-muted-foreground">
                                (jenis tidak bisa diubah)
                            </span>
                        </p>
                        <InputError :message="form.errors.jenis" />
                    </div>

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

                    <div
                        v-if="form.jenis === 'tautan' || form.jenis === 'video'"
                        class="grid gap-2"
                    >
                        <Label for="url">
                            {{
                                form.jenis === 'video'
                                    ? 'Tautan video YouTube atau Vimeo'
                                    : 'Alamat tautan'
                            }}
                        </Label>
                        <Input
                            id="url"
                            v-model="form.url"
                            type="url"
                            required
                            maxlength="2048"
                            :placeholder="urlPlaceholder"
                        />
                        <InputError :message="form.errors.url" />
                    </div>

                    <div v-if="form.jenis === 'file'" class="grid gap-2">
                        <Label for="berkas">
                            {{ material ? 'Tambah berkas' : 'Berkas' }}
                        </Label>
                        <AttachmentList
                            v-if="material && material.lampiran.length"
                            :items="material.lampiran"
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
                            unggah. Jenis: {{ lampiran.ekstensi.join(', ') }}.
                        </p>
                        <InputError
                            v-for="(message, i) in berkasErrors"
                            :key="i"
                            :message="message"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label for="isi">
                            {{
                                form.jenis === 'teks'
                                    ? 'Isi materi'
                                    : 'Keterangan (opsional)'
                            }}
                        </Label>
                        <RichTextEditor
                            id="isi"
                            v-model="form.isi"
                            :invalid="!!form.errors.isi"
                        />
                        <InputError :message="form.errors.isi" />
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
                                    material
                                        ? MaterialController.show(material.id)
                                        : CourseController.show(course.id)
                                "
                            >
                                Batal
                            </Link>
                        </Button>
                        <Button
                            v-if="material"
                            type="button"
                            variant="destructive"
                            class="ml-auto"
                            @click="deleting = true"
                        >
                            Hapus materi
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
                        tampil di materi ini.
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
                    <DialogTitle>Hapus materi?</DialogTitle>
                    <DialogDescription>
                        Materi beserta berkas dan catatan bacanya dihapus.
                        Materi bisa dipulihkan dari tab Materi terhapus.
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
