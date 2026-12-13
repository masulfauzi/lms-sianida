<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Copy, CopyPlus, RefreshCw, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import CourseController from '@/actions/App/Http/Modules/Course/Controllers/CourseController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/course';
import CopyCourseDialog from '@modules/Course/Components/CopyCourseDialog.vue';
import CourseNav from '@modules/Course/Components/CourseNav.vue';
import Textarea from '@modules/Course/Components/Textarea.vue';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type {
    CopyForm,
    CourseAbilities,
    CourseStatus,
    CourseSummary,
    StatusOption,
} from '@modules/Course/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

const props = defineProps<{
    course: CourseSummary & { kode_gabung: string; gabung_aktif: boolean };
    statuses: StatusOption[];
    can: CourseAbilities;
    salin: CopyForm | null;
}>();

const copyOpen = ref(false);

useCourseBreadcrumbs(props.course, {
    title: 'Pengaturan',
    href: CourseController.edit(props.course.id),
});

const form = useForm<{
    nama: string;
    kode: string;
    deskripsi: string;
    status: CourseStatus;
}>({
    nama: props.course.nama,
    kode: props.course.kode ?? '',
    deskripsi: props.course.deskripsi ?? '',
    status: props.course.status,
});

function showErrors(errors: Record<string, string>): void {
    Object.values(errors).forEach((message) => toast.error(message));
}

function submit(): void {
    form.submit(CourseController.update(props.course.id), {
        preserveScroll: true,
    });
}

const confirmRegenerate = ref(false);

function regenerate(): void {
    router.post(
        CourseController.regenerateJoinCode(props.course.id).url,
        {},
        {
            preserveScroll: true,
            onError: showErrors,
            onFinish: () => (confirmRegenerate.value = false),
        },
    );
}

function setJoinEnabled(aktif: boolean): void {
    router.patch(
        CourseController.setJoinEnabled(props.course.id).url,
        { aktif },
        { preserveScroll: true, onError: showErrors },
    );
}

async function copyCode(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.course.kode_gabung);
        toast.success('Kode gabung disalin.');
    } catch {
        toast.error('Gagal menyalin kode.');
    }
}

const confirmDelete = ref(false);

function destroy(): void {
    router.delete(CourseController.destroy(props.course.id).url, {
        onError: showErrors,
        onFinish: () => (confirmDelete.value = false),
    });
}
</script>

<template>
    <Head :title="`Pengaturan ${course.nama}`" />

    <div class="flex max-w-3xl flex-col gap-6 p-4">
        <Heading :title="course.nama" description="Pengaturan course" />

        <CourseNav :course-id="course.id" :can="can" active="pengaturan" />

        <form class="space-y-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="nama">Nama course</Label>
                <Input id="nama" v-model="form.nama" required maxlength="150" />
                <InputError :message="form.errors.nama" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="kode">Kode course (opsional)</Label>
                    <Input id="kode" v-model="form.kode" maxlength="30" />
                    <InputError :message="form.errors.kode" />
                </div>
                <div class="grid gap-2">
                    <Label for="status">Status</Label>
                    <Select v-model="form.status">
                        <SelectTrigger id="status">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="s in statuses"
                                :key="s.value"
                                :value="s.value"
                            >
                                {{ s.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p class="text-xs text-muted-foreground">
                        Draft dan Arsip tidak terlihat oleh siswa.
                    </p>
                    <InputError :message="form.errors.status" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="deskripsi">Deskripsi (opsional)</Label>
                <Textarea id="deskripsi" v-model="form.deskripsi" rows="4" />
                <InputError :message="form.errors.deskripsi" />
            </div>

            <Button type="submit" :disabled="form.processing">Simpan</Button>
        </form>

        <Card>
            <CardHeader>
                <CardTitle>Kode gabung</CardTitle>
                <CardDescription>
                    Siswa dapat bergabung sendiri dengan kode ini selama course
                    berstatus Terbit, berada di tahun ajaran default, dan gabung
                    dengan kode aktif.
                </CardDescription>
            </CardHeader>
            <CardContent class="flex flex-col gap-4">
                <div class="flex flex-wrap items-center gap-2">
                    <code
                        class="rounded-md border bg-muted px-4 py-2 font-mono text-2xl tracking-[0.3em]"
                    >
                        {{ course.kode_gabung }}
                    </code>
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label="Salin kode gabung"
                        @click="copyCode"
                    >
                        <Copy />
                    </Button>
                    <Button variant="outline" @click="confirmRegenerate = true">
                        <RefreshCw />
                        Buat kode baru
                    </Button>
                </div>
                <div class="flex items-center gap-2">
                    <Checkbox
                        id="gabung_aktif"
                        :model-value="course.gabung_aktif"
                        @update:model-value="(v) => setJoinEnabled(v === true)"
                    />
                    <Label for="gabung_aktif">
                        Izinkan siswa bergabung dengan kode
                    </Label>
                </div>
            </CardContent>
        </Card>

        <Card v-if="salin">
            <CardHeader>
                <CardTitle>Salin ke tahun ajaran…</CardTitle>
                <CardDescription>
                    Buat course baru (draft) di tahun ajaran lain
                    <template v-if="salin.tahun_ajaran">
                        dari course {{ salin.tahun_ajaran }} ini
                    </template>
                    beserta section, materi, tugas, dan lampirannya. Tanggal
                    ikut digeser sesuai selisih awal tahun ajaran. Anda akan
                    mendapat notifikasi saat salinan selesai.
                </CardDescription>
            </CardHeader>
            <CardContent class="flex flex-col gap-2">
                <div>
                    <Button
                        variant="outline"
                        :disabled="salin.pending"
                        @click="copyOpen = true"
                    >
                        <CopyPlus />
                        Salin ke tahun ajaran…
                    </Button>
                </div>
                <p v-if="salin.pending" class="text-sm text-muted-foreground">
                    Salinan sebelumnya masih diproses.
                </p>
            </CardContent>
        </Card>

        <CopyCourseDialog
            v-if="salin"
            v-model:open="copyOpen"
            :course="course"
            :salin="salin"
        />

        <Card v-if="can.delete" class="border-destructive/40">
            <CardHeader>
                <CardTitle>Hapus course</CardTitle>
                <CardDescription>
                    Course beserta anggota dan section-nya dihapus. Admin dapat
                    memulihkannya dari daftar &ldquo;Terhapus&rdquo;.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <Button variant="destructive" @click="confirmDelete = true">
                    <Trash2 />
                    Hapus course
                </Button>
            </CardContent>
        </Card>

        <Dialog v-model:open="confirmRegenerate">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Buat kode gabung baru?</DialogTitle>
                    <DialogDescription>
                        Kode lama langsung tidak berlaku. Siswa yang sudah
                        bergabung tetap menjadi anggota.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Batal</Button>
                    </DialogClose>
                    <Button @click="regenerate">Buat kode baru</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="confirmDelete">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Hapus course?</DialogTitle>
                    <DialogDescription>
                        Course {{ course.nama }} akan dihapus beserta anggota
                        dan section-nya.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Batal</Button>
                    </DialogClose>
                    <Button variant="destructive" @click="destroy">
                        Hapus
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
