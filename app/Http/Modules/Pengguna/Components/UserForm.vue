<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { RoleName } from '@/types';
import type { RoleOption } from '@modules/Pengguna/types';

export type UserFormData = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    roles: RoleName[];
};

const props = defineProps<{
    form: InertiaForm<UserFormData>;
    roles: RoleOption[];
    canAssignAdmin: boolean;
    passwordOptional?: boolean;
    /** Akun SSO Sianida: kata sandi dikelola Sianida, kolom kata sandi disembunyikan. */
    sianida?: boolean;
    /** Peran yang tidak boleh diubah dari UI (mis. admin pada akun sendiri). Server tetap memvalidasi. */
    lockedRoles?: RoleName[];
}>();

function toggleRole(role: RoleName, checked: boolean | 'indeterminate'): void {
    const roles = props.form.roles.filter((r) => r !== role);

    if (checked === true) {
        roles.push(role);
    }

    // eslint-disable-next-line vue/no-mutating-props -- form adalah objek useForm milik halaman induk
    props.form.roles = roles;
}

function roleDisabled(role: RoleName): boolean {
    return (
        (role === 'admin' && !props.canAssignAdmin) ||
        (props.lockedRoles ?? []).includes(role)
    );
}
</script>

<template>
    <div class="grid gap-6">
        <div class="grid gap-2">
            <Label for="name">Nama</Label>
            <Input
                id="name"
                v-model="form.name"
                required
                autocomplete="off"
                placeholder="Nama lengkap"
            />
            <InputError :message="form.errors.name" />
        </div>

        <div class="grid gap-2">
            <Label for="email">Email</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                required
                autocomplete="off"
                placeholder="nama@smkn2semarang.sch.id"
            />
            <InputError :message="form.errors.email" />
        </div>

        <p
            v-if="sianida"
            class="rounded-md border p-3 text-sm text-muted-foreground"
        >
            Akun ini masuk lewat Sianida. Kata sandi diubah melalui Sianida, dan
            nama/email diperbarui otomatis setiap login.
        </p>

        <div v-if="!sianida" class="grid gap-2">
            <Label for="password">
                Kata sandi
                <span
                    v-if="passwordOptional"
                    class="font-normal text-muted-foreground"
                >
                    (kosongkan bila tidak diubah)
                </span>
            </Label>
            <PasswordInput
                id="password"
                v-model="form.password"
                :required="!passwordOptional"
                autocomplete="new-password"
            />
            <InputError :message="form.errors.password" />
        </div>

        <div v-if="!sianida" class="grid gap-2">
            <Label for="password_confirmation">Ulangi kata sandi</Label>
            <PasswordInput
                id="password_confirmation"
                v-model="form.password_confirmation"
                :required="!passwordOptional"
                autocomplete="new-password"
            />
        </div>

        <fieldset class="grid gap-3">
            <legend class="mb-2 text-sm font-medium">Peran</legend>
            <div
                v-for="role in roles"
                :key="role.value"
                class="flex items-center gap-2"
            >
                <Checkbox
                    :id="`role-${role.value}`"
                    :model-value="form.roles.includes(role.value)"
                    :disabled="roleDisabled(role.value)"
                    @update:model-value="
                        (checked) => toggleRole(role.value, checked)
                    "
                />
                <Label :for="`role-${role.value}`" class="font-normal">
                    {{ role.label }}
                </Label>
            </div>
            <p class="text-sm text-muted-foreground">
                Tanpa peran, pengguna hanya bisa masuk ke dashboard.
            </p>
            <InputError :message="form.errors.roles" />
        </fieldset>
    </div>
</template>
