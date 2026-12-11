import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
};

/** Item menu dari module.json, dikirim server lewat shared prop `menu`. */
export type ModuleMenuItem = {
    title: string;
    icon: string;
    route: string;
    href: string;
};

export type ModuleMenuGroup = {
    label: string;
    items: ModuleMenuItem[];
};
