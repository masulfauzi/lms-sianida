<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { edit, update } from '@/routes/notifikasi-pengaturan';
import type { NotificationPreference } from '@/types';

const props = defineProps<{
    preferensi: NotificationPreference[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pengaturan notifikasi', href: edit() }],
    },
});

const form = useForm<{ nonaktif: string[] }>({
    nonaktif: props.preferensi.filter((p) => !p.aktif).map((p) => p.jenis),
});

function isOn(jenis: string): boolean {
    return !form.nonaktif.includes(jenis);
}

function toggle(jenis: string, on: boolean): void {
    form.nonaktif = on
        ? form.nonaktif.filter((j) => j !== jenis)
        : [...form.nonaktif, jenis];
}

function submit(): void {
    form.submit(update(), { preserveScroll: true });
}

function errorFor(index: number): string | undefined {
    return (form.errors as Record<string, string>)[`nonaktif.${index}`];
}
</script>

<template>
    <Head title="Pengaturan notifikasi" />

    <h1 class="sr-only">Pengaturan notifikasi</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Notifikasi"
            description="Pilih notifikasi di aplikasi yang ingin Anda terima. Notifikasi yang dimatikan tidak dibuat sama sekali."
        />

        <p v-if="preferensi.length === 0" class="text-sm text-muted-foreground">
            Belum ada jenis notifikasi untuk peran Anda.
        </p>

        <form v-else class="space-y-6" @submit.prevent="submit">
            <div class="space-y-4">
                <div
                    v-for="item in preferensi"
                    :key="item.jenis"
                    class="flex items-start gap-3"
                >
                    <Checkbox
                        :id="`notif-${item.jenis}`"
                        :model-value="isOn(item.jenis)"
                        @update:model-value="
                            (v) => toggle(item.jenis, v === true)
                        "
                    />
                    <div class="grid gap-1 leading-none">
                        <Label :for="`notif-${item.jenis}`">
                            {{ item.label }}
                        </Label>
                        <p
                            v-if="item.keterangan"
                            class="text-sm text-muted-foreground"
                        >
                            {{ item.keterangan }}
                        </p>
                    </div>
                </div>
            </div>

            <InputError :message="form.errors.nonaktif" />
            <template v-for="(_, i) in form.nonaktif" :key="i">
                <InputError :message="errorFor(i)" />
            </template>

            <Button type="submit" :disabled="form.processing">Simpan</Button>
        </form>
    </div>
</template>
