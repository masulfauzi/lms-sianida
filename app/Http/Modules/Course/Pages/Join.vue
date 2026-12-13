<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import JoinCourseController from '@/actions/App/Http/Modules/Course/Controllers/JoinCourseController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/course';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Course', href: index() },
            { title: 'Gabung', href: JoinCourseController.create() },
        ],
    },
});

const form = useForm({ kode_gabung: '' });

function submit(): void {
    form.submit(JoinCourseController.store());
}
</script>

<template>
    <Head title="Gabung course" />

    <div class="max-w-md p-4">
        <Heading
            title="Gabung course"
            description="Masukkan kode gabung yang dibagikan guru Anda."
        />

        <form class="space-y-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="kode_gabung">Kode gabung</Label>
                <Input
                    id="kode_gabung"
                    v-model="form.kode_gabung"
                    required
                    maxlength="20"
                    autocomplete="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    class="font-mono text-lg tracking-[0.3em] uppercase"
                    placeholder="ABC2345"
                />
                <InputError :message="form.errors.kode_gabung" />
            </div>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing">
                    Gabung
                </Button>
                <Button variant="ghost" as-child>
                    <Link :href="index()">Batal</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
