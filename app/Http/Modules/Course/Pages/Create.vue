<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CourseController from '@/actions/App/Http/Modules/Course/Controllers/CourseController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import Textarea from '@modules/Course/Components/Textarea.vue';
import type {
    CourseStatus,
    StatusOption,
    UserOption,
} from '@modules/Course/types';
import { usePeriode } from '@modules/Periode/Components/usePeriode';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Course', href: index() },
            { title: 'Buat', href: CourseController.create() },
        ],
    },
});

const props = defineProps<{
    statuses: StatusOption[];
    assignGuru: boolean;
    gurus: UserOption[];
}>();

const { periode } = usePeriode();

const form = useForm<{
    nama: string;
    kode: string;
    deskripsi: string;
    status: CourseStatus;
    guru_ids: string[];
}>({
    nama: '',
    kode: '',
    deskripsi: '',
    status: 'draft',
    guru_ids: [],
});

const guruSearch = ref('');
const filteredGurus = computed(() => {
    const q = guruSearch.value.trim().toLowerCase();

    return q === ''
        ? props.gurus
        : props.gurus.filter(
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

const guruError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return (
        errors.guru_ids ??
        Object.entries(errors).find(([k]) => k.startsWith('guru_ids.'))?.[1]
    );
});

function submit(): void {
    form.transform((data) =>
        props.assignGuru ? data : { ...data, guru_ids: undefined },
    ).submit(CourseController.store());
}
</script>

<template>
    <Head title="Buat course" />

    <div class="max-w-2xl p-4">
        <Heading
            title="Buat course"
            :description="`Course dibuat pada tahun ajaran ${periode?.active?.nama ?? '-'} (periode aktif sesi ini).`"
        />

        <form class="space-y-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="nama">Nama course</Label>
                <Input
                    id="nama"
                    v-model="form.nama"
                    required
                    maxlength="150"
                    placeholder="Matematika XI TKJ 1"
                />
                <InputError :message="form.errors.nama" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="kode">Kode course (opsional)</Label>
                    <Input
                        id="kode"
                        v-model="form.kode"
                        maxlength="30"
                        placeholder="MTK-XI-TKJ1"
                    />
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
                        Siswa hanya melihat course berstatus Terbit.
                    </p>
                    <InputError :message="form.errors.status" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="deskripsi">Deskripsi (opsional)</Label>
                <Textarea id="deskripsi" v-model="form.deskripsi" rows="4" />
                <InputError :message="form.errors.deskripsi" />
            </div>

            <div v-if="assignGuru" class="grid gap-2">
                <Label>Guru pengampu</Label>
                <Input
                    v-model="guruSearch"
                    placeholder="Cari guru…"
                    aria-label="Cari guru"
                />
                <div class="max-h-60 overflow-y-auto rounded-md border">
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
                Anda otomatis menjadi guru pengampu course ini.
            </p>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing">
                    Simpan
                </Button>
                <Button variant="ghost" as-child>
                    <Link :href="index()">Batal</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
