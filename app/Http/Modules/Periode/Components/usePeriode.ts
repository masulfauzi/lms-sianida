import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import PeriodeAktifController from '@/actions/App/Http/Modules/Periode/Controllers/PeriodeAktifController';
import type { PeriodeProp } from '@modules/Periode/types';

/**
 * Akses prop bersama `periode` dan aksi pindah/kembali ke default.
 */
export function usePeriode() {
    const page = usePage();

    const periode = computed(
        () => (page.props.periode as PeriodeProp | null | undefined) ?? null,
    );

    function showErrors(errors: Record<string, string>): void {
        Object.values(errors).forEach((message) => toast.error(message));
    }

    function switchTo(id: string): void {
        if (id === periode.value?.active?.id) {
            return;
        }

        router.post(
            PeriodeAktifController.update().url,
            { tahun_ajaran_id: id },
            { preserveScroll: true, onError: showErrors },
        );
    }

    function resetToDefault(): void {
        router.delete(PeriodeAktifController.destroy().url, {
            preserveScroll: true,
            onError: showErrors,
        });
    }

    return { periode, switchTo, resetToDefault };
}
