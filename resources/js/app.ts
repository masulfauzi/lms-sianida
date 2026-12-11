import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// Halaman inti: resources/js/pages/**. Halaman modul: app/Http/Modules/{Modul}/Pages/**,
// dirender dari server dengan nama "Modul::Halaman", mis. Inertia::render('Pengguna::Index').
const pages = import.meta.glob<DefineComponent>('./pages/**/*.vue');
const modulePages = import.meta.glob<DefineComponent>(
    '../../app/Http/Modules/*/Pages/**/*.vue',
);

function resolvePage(name: string): Promise<DefineComponent> {
    const [module, page] = name.includes('::')
        ? name.split('::', 2)
        : [null, name];
    const path = module
        ? `../../app/Http/Modules/${module}/Pages/${page}.vue`
        : `./pages/${page}.vue`;
    const loader = module ? modulePages[path] : pages[path];

    if (!loader) {
        throw new Error(`Halaman Inertia tidak ditemukan: ${name} (${path})`);
    }

    return loader();
}

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: resolvePage,
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
