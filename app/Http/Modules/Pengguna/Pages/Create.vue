<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import UserController from '@/actions/App/Http/Modules/Pengguna/Controllers/UserController';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/pengguna';
import UserForm from '@modules/Pengguna/Components/UserForm.vue';
import type { UserFormData } from '@modules/Pengguna/Components/UserForm.vue';
import type { RoleOption } from '@modules/Pengguna/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Pengguna', href: index() },
            { title: 'Tambah', href: UserController.create() },
        ],
    },
});

defineProps<{
    roles: RoleOption[];
    canAssignAdmin: boolean;
}>();

const form = useForm<UserFormData>({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    roles: [],
});

function submit(): void {
    form.submit(UserController.store(), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head title="Tambah pengguna" />

    <div class="max-w-xl p-4">
        <Heading
            title="Tambah pengguna"
            description="Buat akun baru dan tetapkan perannya."
        />

        <form class="space-y-6" @submit.prevent="submit">
            <UserForm
                :form="form"
                :roles="roles"
                :can-assign-admin="canAssignAdmin"
            />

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
