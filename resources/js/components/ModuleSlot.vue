<script setup lang="ts">
import type { Component } from 'vue';
import { computed } from 'vue';

/**
 * Titik sisip UI untuk modul tanpa membuat core bergantung pada modul tertentu.
 * Setiap modul boleh menyediakan `app/Http/Modules/{Modul}/Slots/{Nama}.vue`;
 * `<ModuleSlot name="Header" />` merender semua komponen bernama itu (urut nama modul).
 * Komponen slot mengatur sendiri kapan tampil (mis. dari prop bersama milik modulnya).
 *
 * `module="Materi"` membatasi ke slot milik satu modul (mis. item section yang dimiliki modul
 * tertentu). Atribut lain diteruskan sebagai prop ke komponen slot.
 */
defineOptions({ inheritAttrs: false });

const slots = import.meta.glob<Component>(
    '../../../app/Http/Modules/*/Slots/*.vue',
    { eager: true, import: 'default' },
);

const props = defineProps<{
    name: string;
    module?: string;
}>();

const components = computed(() =>
    Object.keys(slots)
        .filter((path) =>
            path.endsWith(
                props.module
                    ? `/Modules/${props.module}/Slots/${props.name}.vue`
                    : `/Slots/${props.name}.vue`,
            ),
        )
        .sort()
        .map((path) => ({ path, component: slots[path] })),
);
</script>

<template>
    <component
        :is="item.component"
        v-for="item in components"
        :key="item.path"
        v-bind="$attrs"
    />
</template>
