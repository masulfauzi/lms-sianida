<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    CopyPlus,
    Eye,
    EyeOff,
    GraduationCap,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import CourseSectionController from '@/actions/App/Http/Modules/Course/Controllers/CourseSectionController';
import Heading from '@/components/Heading.vue';
import ModuleSlot from '@/components/ModuleSlot.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { index } from '@/routes/course';
import CourseNav from '@modules/Course/Components/CourseNav.vue';
import SectionDialog from '@modules/Course/Components/SectionDialog.vue';
import StatusBadge from '@modules/Course/Components/StatusBadge.vue';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type {
    CopiedFrom,
    CourseAbilities,
    CourseSummary,
    SectionRow,
} from '@modules/Course/types';

const props = defineProps<{
    course: CourseSummary & {
        guru: string[];
        disalin_dari: CopiedFrom | null;
    };
    sections: SectionRow[];
    can: CourseAbilities;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

useCourseBreadcrumbs(props.course);

function showErrors(errors: Record<string, string>): void {
    Object.values(errors).forEach((message) => toast.error(message));
}

function formatDateTime(value: string): string {
    return new Date(value).toLocaleString('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

const dialogOpen = ref(false);
const editing = ref<SectionRow | null>(null);

function openCreate(): void {
    editing.value = null;
    dialogOpen.value = true;
}

function openEdit(section: SectionRow): void {
    editing.value = section;
    dialogOpen.value = true;
}

function params(section: SectionRow) {
    return { course: props.course.id, section: section.id };
}

function move(section: SectionRow, arah: 'naik' | 'turun'): void {
    router.patch(
        CourseSectionController.move(params(section)).url,
        { arah },
        { preserveScroll: true, onError: showErrors },
    );
}

function toggle(section: SectionRow): void {
    router.patch(
        CourseSectionController.setVisible(params(section)).url,
        { aktif: !section.tampil },
        { preserveScroll: true, onError: showErrors },
    );
}

const deleting = ref<SectionRow | null>(null);

function confirmDelete(): void {
    if (!deleting.value) {
        return;
    }

    router.delete(CourseSectionController.destroy(params(deleting.value)).url, {
        preserveScroll: true,
        onError: showErrors,
        onFinish: () => (deleting.value = null),
    });
}
</script>

<template>
    <Head :title="course.nama" />

    <div class="flex flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-col gap-2">
                <Heading
                    :title="course.nama"
                    :description="course.deskripsi ?? undefined"
                />
                <div
                    class="-mt-4 flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
                >
                    <StatusBadge
                        v-if="can.update"
                        :status="course.status"
                        :label="course.status_label"
                    />
                    <span v-if="course.kode">{{ course.kode }}</span>
                    <span class="flex items-center gap-1">
                        <GraduationCap class="size-4" />
                        {{ course.guru.join(', ') || '—' }}
                    </span>
                    <span
                        v-if="course.disalin_dari"
                        class="flex items-center gap-1"
                    >
                        <CopyPlus class="size-4" />
                        Disalin dari {{ course.disalin_dari.nama }}
                        <template v-if="course.disalin_dari.tahun_ajaran">
                            ({{ course.disalin_dari.tahun_ajaran }})
                        </template>
                    </span>
                </div>
            </div>
            <Button v-if="can.manageSections" @click="openCreate">
                <Plus />
                Tambah section
            </Button>
        </div>

        <CourseNav :course-id="course.id" :can="can" active="detail" />

        <div class="flex flex-col gap-4">
            <Card v-for="(section, i) in sections" :key="section.id">
                <CardHeader>
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="flex flex-col gap-1">
                            <CardTitle class="text-base">
                                {{ section.judul }}
                            </CardTitle>
                            <div
                                v-if="can.manageSections"
                                class="flex flex-wrap gap-1"
                            >
                                <Badge
                                    v-if="!section.tampil"
                                    variant="secondary"
                                >
                                    Disembunyikan
                                </Badge>
                                <Badge
                                    v-else-if="!section.terlihat_siswa"
                                    variant="outline"
                                >
                                    Tampil mulai
                                    {{
                                        formatDateTime(
                                            section.tampil_mulai as string,
                                        )
                                    }}
                                </Badge>
                            </div>
                        </div>
                        <div v-if="can.manageSections" class="flex gap-1">
                            <Button
                                variant="ghost"
                                size="icon"
                                :disabled="i === 0"
                                :aria-label="`Naikkan ${section.judul}`"
                                @click="move(section, 'naik')"
                            >
                                <ArrowUp />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                :disabled="i === sections.length - 1"
                                :aria-label="`Turunkan ${section.judul}`"
                                @click="move(section, 'turun')"
                            >
                                <ArrowDown />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="
                                    section.tampil
                                        ? `Sembunyikan ${section.judul}`
                                        : `Tampilkan ${section.judul}`
                                "
                                @click="toggle(section)"
                            >
                                <EyeOff v-if="section.tampil" />
                                <Eye v-else />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`Ubah ${section.judul}`"
                                @click="openEdit(section)"
                            >
                                <Pencil />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="text-destructive"
                                :aria-label="`Hapus ${section.judul}`"
                                @click="deleting = section"
                            >
                                <Trash2 />
                            </Button>
                        </div>
                    </div>
                    <CardDescription
                        v-if="section.deskripsi"
                        class="whitespace-pre-line"
                    >
                        {{ section.deskripsi }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="flex flex-col gap-2">
                    <!-- Isi section dari modul hilir (Materi, Tugas), diurutkan bersama lewat urutan. -->
                    <ModuleSlot
                        v-for="(item, j) in section.items"
                        :key="`${item.modul}:${item.id}`"
                        name="SectionItem"
                        :module="item.modul"
                        :item="item"
                        :course-id="course.id"
                        :section-id="section.id"
                        :first="j === 0"
                        :last="j === section.items.length - 1"
                    />
                    <div
                        v-if="section.items.length === 0"
                        class="rounded-lg border border-dashed p-4 text-center text-sm text-muted-foreground"
                    >
                        Belum ada materi atau tugas.
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <ModuleSlot
                            name="SectionActions"
                            :course-id="course.id"
                            :section-id="section.id"
                        />
                    </div>
                </CardContent>
            </Card>

            <div
                v-if="sections.length === 0"
                class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                {{
                    can.manageSections
                        ? 'Belum ada section. Tambahkan section untuk mulai menyusun materi dan tugas.'
                        : 'Belum ada konten yang ditampilkan.'
                }}
            </div>
        </div>

        <SectionDialog
            v-if="can.manageSections"
            v-model:open="dialogOpen"
            :course-id="course.id"
            :section="editing"
        />

        <Dialog
            :open="deleting !== null"
            @update:open="(open) => !open && (deleting = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Hapus section?</DialogTitle>
                    <DialogDescription>
                        Section &ldquo;{{ deleting?.judul }}&rdquo; akan dihapus
                        beserta isinya.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Batal</Button>
                    </DialogClose>
                    <Button variant="destructive" @click="confirmDelete">
                        Hapus
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
