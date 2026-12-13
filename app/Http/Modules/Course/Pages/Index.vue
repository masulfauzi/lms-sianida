<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { KeyRound, Plus, RotateCcw, Search } from '@lucide/vue';
import { ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import CourseController from '@/actions/App/Http/Modules/Course/Controllers/CourseController';
import JoinCourseController from '@/actions/App/Http/Modules/Course/Controllers/JoinCourseController';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/course';
import CourseCardItem from '@modules/Course/Components/CourseCardItem.vue';
import type { CourseCard, Paginated } from '@modules/Course/types';
import { usePeriode } from '@modules/Periode/Components/usePeriode';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Course', href: index() }],
    },
});

const props = defineProps<{
    items: Paginated<CourseCard & { can: { restore: boolean } }>;
    filters: { search: string; status: string | null };
    can: {
        create: boolean;
        join: boolean;
        viewTrashed: boolean;
        viewAll: boolean;
    };
}>();

const { periode } = usePeriode();
const search = ref(props.filters.search);
const status = ref(props.filters.status ?? 'active');

let timer: ReturnType<typeof setTimeout> | undefined;

function reload(): void {
    router.get(
        index(),
        {
            search: search.value || undefined,
            status: status.value === 'deleted' ? 'deleted' : undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(reload, 300);
});
watch(status, reload);

function pageLabel(label: string): string {
    return label
        .replace('&laquo;', '«')
        .replace('&raquo;', '»')
        .replace('Previous', 'Sebelumnya')
        .replace('Next', 'Berikutnya');
}

function restore(course: CourseCard): void {
    router.patch(
        CourseController.restore(course.id).url,
        {},
        {
            preserveScroll: true,
            onError: (errors) =>
                Object.values(errors).forEach((m) => toast.error(m)),
        },
    );
}
</script>

<template>
    <Head title="Course" />

    <div class="flex flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Course"
                :description="
                    can.viewAll
                        ? `Semua course pada tahun ajaran ${periode?.active?.nama ?? '-'}.`
                        : `Course Anda pada tahun ajaran ${periode?.active?.nama ?? '-'}.`
                "
            />
            <div class="flex flex-wrap gap-2">
                <Button v-if="can.join" variant="outline" as-child>
                    <Link :href="JoinCourseController.create()">
                        <KeyRound />
                        Gabung dengan kode
                    </Link>
                </Button>
                <Button v-if="can.create" as-child>
                    <Link :href="CourseController.create()">
                        <Plus />
                        Buat course
                    </Link>
                </Button>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <div class="relative w-full max-w-xs">
                <Search
                    class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    class="pl-8"
                    placeholder="Cari nama atau kode…"
                    aria-label="Cari course"
                />
            </div>
            <Select v-if="can.viewTrashed" v-model="status">
                <SelectTrigger class="w-40" aria-label="Filter status">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="active">Aktif</SelectItem>
                    <SelectItem value="deleted">Terhapus</SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div
            v-if="items.data.length"
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
        >
            <div
                v-for="course in items.data"
                :key="course.id"
                class="flex flex-col gap-2"
            >
                <CourseCardItem
                    :course="course"
                    :show-status="can.viewAll || course.peran_saya === 'guru'"
                />
                <Button
                    v-if="course.can.restore"
                    variant="outline"
                    size="sm"
                    @click="restore(course)"
                >
                    <RotateCcw />
                    Pulihkan
                </Button>
            </div>
        </div>
        <div
            v-else
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            <template v-if="filters.status === 'deleted'">
                Tidak ada course terhapus pada periode ini.
            </template>
            <template v-else-if="filters.search">
                Tidak ada course yang cocok.
            </template>
            <template v-else-if="can.join">
                Anda belum terdaftar di course mana pun. Minta kode gabung ke
                guru Anda lalu pilih &ldquo;Gabung dengan kode&rdquo;.
            </template>
            <template v-else>Belum ada course pada periode ini.</template>
        </div>

        <div
            v-if="items.total > items.data.length"
            class="flex flex-wrap items-center justify-between gap-2 text-sm"
        >
            <p class="text-muted-foreground">
                Menampilkan {{ items.from }}–{{ items.to }} dari
                {{ items.total }} course
            </p>
            <div class="flex flex-wrap gap-1">
                <template v-for="(link, i) in items.links" :key="i">
                    <Button
                        v-if="link.url"
                        :variant="link.active ? 'default' : 'outline'"
                        size="sm"
                        as-child
                    >
                        <Link :href="link.url" preserve-scroll preserve-state>
                            {{ pageLabel(link.label) }}
                        </Link>
                    </Button>
                </template>
            </div>
        </div>
    </div>
</template>
