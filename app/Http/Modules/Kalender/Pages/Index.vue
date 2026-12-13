<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { defineAsyncComponent, h } from 'vue';
import Heading from '@/components/Heading.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { index } from '@/routes/kalender';
import { usePeriode } from '@modules/Periode/Components/usePeriode';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kalender', href: index() }],
    },
});

defineProps<{ zonaWaktu: string }>();

// FullCalendar hanya dimuat di halaman ini (chunk terpisah).
const DeadlineCalendar = defineAsyncComponent({
    loader: () => import('@modules/Kalender/Components/DeadlineCalendar.vue'),
    loadingComponent: {
        render: () => h(Skeleton, { class: 'h-[32rem] w-full' }),
    },
    delay: 0,
});

const { periode } = usePeriode();
</script>

<template>
    <Head title="Kalender" />

    <div class="flex flex-col gap-4 p-4">
        <Heading
            title="Kalender tenggat"
            :description="
                periode?.active
                    ? `Tenggat tugas di course Anda, tahun ajaran ${periode.active.nama}.`
                    : 'Tenggat tugas di course Anda.'
            "
        />

        <!-- Dipasang ulang saat periode aktif berganti agar data rentang tidak tertinggal. -->
        <DeadlineCalendar
            :key="periode?.active?.id ?? 'none'"
            :zona-waktu="zonaWaktu"
        />
    </div>
</template>
