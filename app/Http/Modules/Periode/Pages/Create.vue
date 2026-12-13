<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import TahunAjaranController from '@/actions/App/Http/Modules/Periode/Controllers/TahunAjaranController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/periode';
import TahunAjaranForm from '@modules/Periode/Components/TahunAjaranForm.vue';
import type { TahunAjaranFormData } from '@modules/Periode/Components/TahunAjaranForm.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Tahun Ajaran', href: index() },
            { title: 'Tambah', href: TahunAjaranController.create() },
        ],
    },
});

const props = defineProps<{
    hasDefault: boolean;
}>();

const form = useForm<TahunAjaranFormData>({
    nama: '',
    mulai: '',
    selesai: '',
    is_default: !props.hasDefault,
});

function submit(): void {
    form.submit(TahunAjaranController.store());
}
</script>

<template>
    <Head title="Tambah tahun ajaran" />

    <div class="max-w-xl p-4">
        <Heading
            title="Tambah tahun ajaran"
            description="Tahun ajaran baru, mis. 2026/2027 (1 Juli 2026 – 30 Juni 2027)."
        />

        <form class="space-y-6" @submit.prevent="submit">
            <TahunAjaranForm :form="form" />

            <div class="grid gap-2">
                <div class="flex items-center gap-2">
                    <Checkbox
                        id="is_default"
                        :model-value="form.is_default"
                        :disabled="!hasDefault"
                        @update:model-value="
                            (value) => (form.is_default = value === true)
                        "
                    />
                    <Label for="is_default">Jadikan default</Label>
                </div>
                <p v-if="!hasDefault" class="text-xs text-muted-foreground">
                    Belum ada tahun ajaran default, jadi tahun ajaran ini
                    otomatis menjadi default.
                </p>
                <InputError :message="form.errors.is_default" />
            </div>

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
