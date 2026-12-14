<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import UserController from '@/actions/App/Http/Modules/Pengguna/Controllers/UserController';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/pengguna';
import type { RoleName } from '@/types';
import UserForm from '@modules/Pengguna/Components/UserForm.vue';
import type { UserFormData } from '@modules/Pengguna/Components/UserForm.vue';
import type { EditableUser, RoleOption } from '@modules/Pengguna/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pengguna', href: index() }],
    },
});

const props = defineProps<{
    user: EditableUser;
    roles: RoleOption[];
    canAssignAdmin: boolean;
}>();

// Admin tidak boleh mencabut peran admin miliknya sendiri (juga ditolak oleh server).
const lockedRoles: RoleName[] =
    props.user.is_self && props.user.roles.includes('admin') ? ['admin'] : [];

const form = useForm<UserFormData>({
    name: props.user.name,
    email: props.user.email,
    password: '',
    password_confirmation: '',
    roles: [...props.user.roles],
});

function submit(): void {
    form.submit(UserController.update(props.user.id), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head :title="`Ubah ${user.name}`" />

    <div class="max-w-xl p-4">
        <Heading
            title="Ubah pengguna"
            :description="`Perbarui data dan peran ${user.name}.`"
        />

        <form class="space-y-6" @submit.prevent="submit">
            <UserForm
                :form="form"
                :roles="roles"
                :can-assign-admin="canAssignAdmin"
                :locked-roles="lockedRoles"
                password-optional
                :sianida="user.sianida"
            />

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing">
                    Simpan perubahan
                </Button>
                <Button variant="ghost" as-child>
                    <Link :href="index()">Batal</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
