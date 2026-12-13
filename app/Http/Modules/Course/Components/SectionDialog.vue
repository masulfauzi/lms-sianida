<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import CourseSectionController from '@/actions/App/Http/Modules/Course/Controllers/CourseSectionController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import Textarea from '@modules/Course/Components/Textarea.vue';
import type { SectionRow } from '@modules/Course/types';

const props = defineProps<{
    courseId: string;
    /** null = section baru. */
    section: SectionRow | null;
}>();

const open = defineModel<boolean>('open', { required: true });

const form = useForm({
    judul: '',
    deskripsi: '',
    tampil: true,
    /** Nilai input datetime-local (waktu lokal browser). */
    tampil_mulai: '',
});

/** ISO (UTC) -> "YYYY-MM-DDTHH:mm" waktu lokal untuk input datetime-local. */
function toLocalInput(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const d = new Date(iso);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

watch(open, (value) => {
    if (value) {
        form.clearErrors();
        form.judul = props.section?.judul ?? '';
        form.deskripsi = props.section?.deskripsi ?? '';
        form.tampil = props.section?.tampil ?? true;
        form.tampil_mulai = toLocalInput(props.section?.tampil_mulai ?? null);
    }
});

function submit(): void {
    const action = props.section
        ? CourseSectionController.update({
              course: props.courseId,
              section: props.section.id,
          })
        : CourseSectionController.store(props.courseId);

    form.transform((data) => ({
        ...data,
        // Kirim dalam UTC agar tidak bergantung zona waktu server.
        tampil_mulai: data.tampil_mulai
            ? new Date(data.tampil_mulai).toISOString()
            : null,
    })).submit(action, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <form class="grid gap-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{ section ? 'Ubah section' : 'Tambah section' }}
                    </DialogTitle>
                    <DialogDescription>
                        Section mengelompokkan materi dan tugas, mis. per
                        pertemuan atau bab.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="judul">Judul</Label>
                    <Input
                        id="judul"
                        v-model="form.judul"
                        required
                        maxlength="150"
                    />
                    <InputError :message="form.errors.judul" />
                </div>

                <div class="grid gap-2">
                    <Label for="section-deskripsi">Deskripsi (opsional)</Label>
                    <Textarea
                        id="section-deskripsi"
                        v-model="form.deskripsi"
                        rows="3"
                    />
                    <InputError :message="form.errors.deskripsi" />
                </div>

                <div class="flex items-center gap-2">
                    <Checkbox
                        id="tampil"
                        :model-value="form.tampil"
                        @update:model-value="(v) => (form.tampil = v === true)"
                    />
                    <Label for="tampil">Tampilkan ke siswa</Label>
                </div>

                <div class="grid gap-2">
                    <Label for="tampil_mulai">Mulai tampil (opsional)</Label>
                    <Input
                        id="tampil_mulai"
                        v-model="form.tampil_mulai"
                        type="datetime-local"
                    />
                    <p class="text-xs text-muted-foreground">
                        Kosongkan agar langsung terlihat. Siswa baru melihat
                        section ini mulai waktu tersebut.
                    </p>
                    <InputError :message="form.errors.tampil_mulai" />
                </div>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="open = false"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
