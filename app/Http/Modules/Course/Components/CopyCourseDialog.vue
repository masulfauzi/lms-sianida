<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import CourseCopyController from '@/actions/App/Http/Modules/Course/Controllers/CourseCopyController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
import type { CopyForm, CourseSummary } from '@modules/Course/types';

const props = defineProps<{
    course: CourseSummary;
    salin: CopyForm;
}>();

const open = defineModel<boolean>('open', { required: true });

const form = useForm<{
    tahun_ajaran_id: string;
    nama: string;
    kode: string;
    guru_ids: string[];
}>({
    tahun_ajaran_id: '',
    nama: props.course.nama,
    kode: props.course.kode ?? '',
    guru_ids: [],
});

watch(open, (value) => {
    if (value) {
        form.reset();
        form.clearErrors();
    }
});

const target = computed(() =>
    props.salin.options.find((o) => o.id === form.tahun_ajaran_id),
);

const shiftText = computed(() => {
    const days = target.value?.geser_hari;

    if (days === undefined) {
        return null;
    }

    if (days === 0) {
        return 'Tanggal tidak digeser (tanggal mulai tahun ajaran sama).';
    }

    return `Tanggal digeser ${days > 0 ? '+' : '−'}${Math.abs(days)} hari.`;
});

const guruSearch = ref('');
const filteredGurus = computed(() => {
    const q = guruSearch.value.trim().toLowerCase();

    return q === ''
        ? props.salin.gurus
        : props.salin.gurus.filter(
              (g) =>
                  g.name.toLowerCase().includes(q) ||
                  g.email.toLowerCase().includes(q),
          );
});

function toggleGuru(id: string, checked: boolean): void {
    form.guru_ids = checked
        ? [...form.guru_ids, id]
        : form.guru_ids.filter((g) => g !== id);
}

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const guruError = computed(
    () =>
        errors.value.guru_ids ??
        Object.entries(errors.value).find(([k]) =>
            k.startsWith('guru_ids.'),
        )?.[1],
);

function submit(): void {
    form.transform((data) => ({
        ...data,
        kode: data.kode.trim() === '' ? null : data.kode,
        guru_ids: props.salin.assignGuru ? data.guru_ids : undefined,
    })).submit(CourseCopyController.store(props.course.id), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Salin ke tahun ajaran…</DialogTitle>
                    <DialogDescription>
                        Section, materi, tugas, dan lampirannya disalin ke
                        course baru berstatus draft dengan kode gabung baru.
                        Siswa, jawaban, nilai, dan catatan baca tidak disalin;
                        tugas hasil salinan berstatus draf.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="salin-tahun-ajaran">Tahun ajaran tujuan</Label>
                    <Select v-model="form.tahun_ajaran_id">
                        <SelectTrigger id="salin-tahun-ajaran">
                            <SelectValue placeholder="Pilih tahun ajaran" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="o in salin.options"
                                :key="o.id"
                                :value="o.id"
                            >
                                {{ o.nama }}
                                <template v-if="o.is_current">
                                    (tahun ajaran course ini)
                                </template>
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p
                        v-if="shiftText"
                        class="text-sm text-muted-foreground"
                        data-test="geser-tanggal"
                    >
                        {{ shiftText }} Tampil mulai section, dibuka, tenggat,
                        dan batas terlambat tugas ikut digeser (jam tetap, WIB).
                    </p>
                    <InputError :message="form.errors.tahun_ajaran_id" />
                </div>

                <div class="grid gap-2">
                    <Label for="salin-nama">Nama course baru</Label>
                    <Input
                        id="salin-nama"
                        v-model="form.nama"
                        required
                        maxlength="150"
                    />
                    <InputError :message="form.errors.nama" />
                </div>

                <div class="grid gap-2">
                    <Label for="salin-kode">Kode course baru (opsional)</Label>
                    <Input id="salin-kode" v-model="form.kode" maxlength="30" />
                    <InputError :message="form.errors.kode" />
                </div>

                <div v-if="salin.assignGuru" class="grid gap-2">
                    <Label>Guru pengampu course baru</Label>
                    <Input
                        v-model="guruSearch"
                        placeholder="Cari guru…"
                        aria-label="Cari guru"
                    />
                    <div class="max-h-48 overflow-y-auto rounded-md border">
                        <label
                            v-for="guru in filteredGurus"
                            :key="guru.id"
                            class="flex cursor-pointer items-center gap-3 border-b px-3 py-2 text-sm last:border-b-0"
                        >
                            <Checkbox
                                :model-value="form.guru_ids.includes(guru.id)"
                                @update:model-value="
                                    (v) => toggleGuru(guru.id, v === true)
                                "
                            />
                            <span>
                                {{ guru.name }}
                                <span class="text-muted-foreground">
                                    · {{ guru.email }}
                                </span>
                            </span>
                        </label>
                        <p
                            v-if="filteredGurus.length === 0"
                            class="px-3 py-4 text-center text-sm text-muted-foreground"
                        >
                            Tidak ada akun guru aktif.
                        </p>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ form.guru_ids.length }} guru dipilih.
                    </p>
                    <InputError :message="guruError" />
                </div>
                <p v-else class="text-sm text-muted-foreground">
                    Anda menjadi satu-satunya guru course baru (guru pendamping
                    tidak ikut disalin).
                </p>

                <InputError :message="errors.salin" />

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Batal
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        :disabled="form.processing || !form.tahun_ajaran_id"
                    >
                        Salin
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
