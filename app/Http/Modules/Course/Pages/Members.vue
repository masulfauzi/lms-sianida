<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Search, UserMinus, UserPlus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import CourseMemberController from '@/actions/App/Http/Modules/Course/Controllers/CourseMemberController';
import Heading from '@/components/Heading.vue';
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
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/course';
import CourseNav from '@modules/Course/Components/CourseNav.vue';
import { useCourseBreadcrumbs } from '@modules/Course/Components/useCourseBreadcrumbs';
import type {
    CourseAbilities,
    CourseSummary,
    MemberRow,
    UserOption,
} from '@modules/Course/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Course', href: index() }] },
});

const props = defineProps<{
    course: CourseSummary;
    members: MemberRow[];
    kandidat?: UserOption[];
    can: CourseAbilities;
}>();

useCourseBreadcrumbs(props.course, {
    title: 'Anggota',
    href: CourseMemberController.index(props.course.id),
});

const gurus = computed(() => props.members.filter((m) => m.peran === 'guru'));
const siswa = computed(() => props.members.filter((m) => m.peran === 'siswa'));

function showErrors(errors: Record<string, string>): void {
    Object.values(errors).forEach((message) => toast.error(message));
}

function formatDate(value: string): string {
    return new Date(value).toLocaleDateString('id-ID', { dateStyle: 'medium' });
}

// Cari kandidat lewat partial reload (prop `kandidat` hanya dihitung bila diminta).
const peran = ref<'siswa' | 'guru'>('siswa');
const cari = ref('');
const searching = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

function loadCandidates(): void {
    searching.value = true;
    router.reload({
        only: ['kandidat'],
        data: { peran: peran.value, cari: cari.value || undefined },
        onFinish: () => (searching.value = false),
    });
}

watch(cari, () => {
    clearTimeout(timer);
    timer = setTimeout(loadCandidates, 300);
});
watch(peran, loadCandidates);

function add(user: UserOption): void {
    router.post(
        CourseMemberController.store(props.course.id).url,
        { user_id: user.id, peran: peran.value },
        {
            preserveScroll: true,
            onError: showErrors,
            onSuccess: loadCandidates,
        },
    );
}

const removing = ref<MemberRow | null>(null);

function confirmRemove(): void {
    if (!removing.value) {
        return;
    }

    router.delete(
        CourseMemberController.destroy({
            course: props.course.id,
            member: removing.value.id,
        }).url,
        {
            preserveScroll: true,
            onError: showErrors,
            onFinish: () => (removing.value = null),
        },
    );
}
</script>

<template>
    <Head :title="`Anggota ${course.nama}`" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            :title="course.nama"
            :description="`${gurus.length} guru · ${siswa.length} siswa`"
        />

        <CourseNav :course-id="course.id" :can="can" active="anggota" />

        <Card>
            <CardHeader>
                <CardTitle>Tambah anggota</CardTitle>
                <CardDescription>
                    Cari akun aktif berperan siswa atau guru (guru pendamping).
                    Anggota yang pernah dikeluarkan akan dimasukkan kembali.
                </CardDescription>
            </CardHeader>
            <CardContent class="flex flex-col gap-3">
                <div class="flex flex-wrap gap-2">
                    <Select v-model="peran">
                        <SelectTrigger class="w-36" aria-label="Peran">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="siswa">Siswa</SelectItem>
                            <SelectItem value="guru">Guru</SelectItem>
                        </SelectContent>
                    </Select>
                    <div class="relative w-full max-w-sm">
                        <Search
                            class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                        />
                        <Input
                            v-model="cari"
                            class="pl-8"
                            placeholder="Cari nama atau email…"
                            aria-label="Cari akun"
                            @focus="kandidat === undefined && loadCandidates()"
                        />
                    </div>
                </div>
                <ul
                    v-if="kandidat !== undefined"
                    class="divide-y rounded-md border"
                >
                    <li
                        v-for="user in kandidat"
                        :key="user.id"
                        class="flex items-center justify-between gap-2 px-3 py-2 text-sm"
                    >
                        <span>
                            {{ user.name }}
                            <span class="text-muted-foreground">
                                · {{ user.email }}
                            </span>
                        </span>
                        <Button size="sm" variant="outline" @click="add(user)">
                            <UserPlus />
                            Tambah
                        </Button>
                    </li>
                    <li
                        v-if="kandidat.length === 0"
                        class="px-3 py-4 text-center text-sm text-muted-foreground"
                    >
                        {{
                            searching
                                ? 'Mencari…'
                                : 'Tidak ada akun yang cocok.'
                        }}
                    </li>
                </ul>
            </CardContent>
        </Card>

        <div
            v-for="group in [
                { title: 'Guru', rows: gurus },
                { title: 'Siswa', rows: siswa },
            ]"
            :key="group.title"
            class="overflow-x-auto rounded-xl border"
        >
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">
                            {{ group.title }} ({{ group.rows.length }})
                        </th>
                        <th class="px-4 py-3 font-medium">Cara masuk</th>
                        <th class="px-4 py-3 font-medium">Bergabung</th>
                        <th class="px-4 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="member in group.rows"
                        :key="member.id"
                        class="border-t"
                    >
                        <td class="px-4 py-3">
                            <div class="font-medium">
                                {{ member.name }}
                                <Badge
                                    v-if="member.is_self"
                                    variant="secondary"
                                >
                                    Anda
                                </Badge>
                                <Badge
                                    v-if="!member.aktif"
                                    variant="destructive"
                                >
                                    Nonaktif
                                </Badge>
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ member.email }}
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            {{ member.cara_masuk_label }}
                            <span
                                v-if="member.ditambahkan_oleh"
                                class="text-xs text-muted-foreground"
                            >
                                oleh {{ member.ditambahkan_oleh }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            {{ formatDate(member.bergabung_pada) }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            <Button
                                variant="ghost"
                                size="icon"
                                class="text-destructive"
                                :disabled="
                                    member.peran === 'guru' && gurus.length <= 1
                                "
                                :aria-label="`Keluarkan ${member.name}`"
                                @click="removing = member"
                            >
                                <UserMinus />
                            </Button>
                        </td>
                    </tr>
                    <tr v-if="group.rows.length === 0">
                        <td
                            colspan="4"
                            class="px-4 py-6 text-center text-muted-foreground"
                        >
                            Belum ada {{ group.title.toLowerCase() }}.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Dialog
            :open="removing !== null"
            @update:open="(open) => !open && (removing = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Keluarkan anggota?</DialogTitle>
                    <DialogDescription>
                        {{ removing?.name }} dikeluarkan dari course ini dan
                        tidak lagi bisa membukanya.
                        <template v-if="removing?.is_self">
                            Anda mengeluarkan diri sendiri.
                        </template>
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Batal</Button>
                    </DialogClose>
                    <Button variant="destructive" @click="confirmRemove">
                        Keluarkan
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
