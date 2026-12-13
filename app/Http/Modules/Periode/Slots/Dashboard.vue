<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarDays, RotateCcw, TriangleAlert } from '@lucide/vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/periode';
import { usePeriode } from '@modules/Periode/Components/usePeriode';

const { periode, switchTo, resetToDefault } = usePeriode();

function onSelect(value: unknown): void {
    if (typeof value === 'string') {
        switchTo(value);
    }
}
</script>

<template>
    <template v-if="periode">
        <Alert v-if="!periode.active" variant="destructive">
            <TriangleAlert />
            <AlertTitle>Belum ada tahun ajaran default</AlertTitle>
            <AlertDescription>
                <p v-if="periode.can_manage">
                    Tambahkan tahun ajaran atau tetapkan salah satunya sebagai
                    default di
                    <Link :href="index()" class="underline underline-offset-4">
                        halaman Tahun Ajaran
                    </Link>
                    .
                </p>
                <p v-else>
                    Hubungi admin untuk menetapkan tahun ajaran default.
                </p>
            </AlertDescription>
        </Alert>

        <Card v-else>
            <CardHeader>
                <CardTitle class="flex flex-wrap items-center gap-2">
                    <CalendarDays class="size-5" />
                    Tahun ajaran {{ periode.active.nama }}
                    <Badge v-if="periode.is_default" variant="secondary">
                        default
                    </Badge>
                    <Badge v-else variant="destructive">bukan default</Badge>
                </CardTitle>
                <CardDescription v-if="periode.can_switch">
                    Periode aktif untuk sesi ini. Anda dapat berpindah ke tahun
                    ajaran lain (termasuk yang sudah lewat); pilihan kembali ke
                    default setelah keluar.
                </CardDescription>
                <CardDescription v-else>
                    Tahun ajaran yang sedang berjalan.
                </CardDescription>
            </CardHeader>
            <CardContent
                v-if="periode.can_switch"
                class="flex flex-wrap items-center gap-2"
            >
                <Select
                    :model-value="periode.active.id"
                    @update:model-value="onSelect"
                >
                    <SelectTrigger
                        class="w-56"
                        aria-label="Pilih periode aktif"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="option in periode.options"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.nama }}
                            <span v-if="option.is_default">(default)</span>
                        </SelectItem>
                    </SelectContent>
                </Select>
                <Button
                    v-if="!periode.is_default"
                    variant="outline"
                    @click="resetToDefault"
                >
                    <RotateCcw />
                    Kembali ke default
                </Button>
            </CardContent>
        </Card>
    </template>
</template>
