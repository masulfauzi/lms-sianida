<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import TahunAjaranController from '@/actions/App/Http/Modules/Periode/Controllers/TahunAjaranController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/periode';
import TahunAjaranForm from '@modules/Periode/Components/TahunAjaranForm.vue';
import type { TahunAjaranFormData } from '@modules/Periode/Components/TahunAjaranForm.vue';
import type { EditableTahunAjaran } from '@modules/Periode/types';

const props = defineProps<{
    tahunAjaran: EditableTahunAjaran;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tahun Ajaran', href: index() }],
    },
});

const form = useForm<TahunAjaranFormData>({
    nama: props.tahunAjaran.nama,
    mulai: props.tahunAjaran.mulai,
    selesai: props.tahunAjaran.selesai,
});

function submit(): void {
    form.submit(TahunAjaranController.update(props.tahunAjaran.id));
}
</script>

<template>
    <Head :title="`Ubah tahun ajaran ${tahunAjaran.nama}`" />

    <div class="max-w-xl p-4">
        <div class="flex items-start gap-2">
            <Heading
                :title="`Ubah tahun ajaran ${tahunAjaran.nama}`"
                description="Default diatur dari daftar tahun ajaran."
            />
            <Badge v-if="tahunAjaran.is_default" variant="secondary">
                default
            </Badge>
        </div>

        <form class="space-y-6" @submit.prevent="submit">
            <TahunAjaranForm :form="form" />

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
