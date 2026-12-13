<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarDays, Check, ChevronDown, RotateCcw } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { index } from '@/routes/periode';
import { usePeriode } from '@modules/Periode/Components/usePeriode';

// Selalu tampil di header: periode yang sedang dipakai, ditandai bila bukan default.
const { periode, switchTo, resetToDefault } = usePeriode();
</script>

<template>
    <template v-if="periode">
        <div
            v-if="!periode.active"
            class="flex items-center gap-2 text-sm text-destructive"
        >
            <CalendarDays class="size-4" />
            <span>Belum ada tahun ajaran default</span>
            <Link
                v-if="periode.can_manage"
                :href="index()"
                class="underline underline-offset-4"
            >
                Atur
            </Link>
        </div>

        <DropdownMenu v-else-if="periode.can_switch">
            <DropdownMenuTrigger as-child>
                <Button
                    variant="outline"
                    size="sm"
                    class="gap-2"
                    :aria-label="`Periode aktif ${periode.active.nama}, ganti periode`"
                >
                    <CalendarDays />
                    <span>{{ periode.active.nama }}</span>
                    <Badge
                        v-if="!periode.is_default"
                        variant="destructive"
                        class="px-1.5 py-0 text-[10px]"
                    >
                        bukan default
                    </Badge>
                    <ChevronDown class="opacity-60" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="min-w-56">
                <DropdownMenuLabel>Periode aktif (sesi ini)</DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    v-for="option in periode.options"
                    :key="option.id"
                    @select="switchTo(option.id)"
                >
                    <Check
                        :class="
                            option.id === periode.active.id
                                ? 'opacity-100'
                                : 'opacity-0'
                        "
                    />
                    <span>{{ option.nama }}</span>
                    <span
                        v-if="option.is_default"
                        class="ml-auto text-xs text-muted-foreground"
                    >
                        default
                    </span>
                </DropdownMenuItem>
                <template v-if="!periode.is_default">
                    <DropdownMenuSeparator />
                    <DropdownMenuItem @select="resetToDefault">
                        <RotateCcw />
                        Kembali ke default
                    </DropdownMenuItem>
                </template>
            </DropdownMenuContent>
        </DropdownMenu>

        <div
            v-else
            class="flex items-center gap-2 text-sm text-muted-foreground"
        >
            <CalendarDays class="size-4" />
            <span>Tahun ajaran {{ periode.active.nama }}</span>
        </div>
    </template>
</template>
