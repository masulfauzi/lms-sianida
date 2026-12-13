<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type TahunAjaranFormData = {
    nama: string;
    mulai: string;
    selesai: string;
    is_default?: boolean;
};

defineProps<{
    form: InertiaForm<TahunAjaranFormData>;
}>();
</script>

<template>
    <div class="grid gap-6">
        <div class="grid gap-2">
            <Label for="nama">Nama</Label>
            <Input
                id="nama"
                v-model="form.nama"
                required
                autocomplete="off"
                inputmode="numeric"
                pattern="\d{4}/\d{4}"
                placeholder="2026/2027"
            />
            <p class="text-xs text-muted-foreground">
                Format TTTT/TTTT; tahun kedua satu tahun setelah tahun pertama.
            </p>
            <InputError :message="form.errors.nama" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="mulai">Tanggal mulai</Label>
                <Input id="mulai" v-model="form.mulai" type="date" required />
                <InputError :message="form.errors.mulai" />
            </div>
            <div class="grid gap-2">
                <Label for="selesai">Tanggal selesai</Label>
                <Input
                    id="selesai"
                    v-model="form.selesai"
                    type="date"
                    required
                    :min="form.mulai || undefined"
                />
                <InputError :message="form.errors.selesai" />
            </div>
        </div>
    </div>
</template>
