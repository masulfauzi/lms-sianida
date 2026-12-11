import type { RoleName } from '@/types';

export type RoleOption = {
    value: RoleName;
    label: string;
};

export type UserRow = {
    id: number;
    name: string;
    email: string;
    roles: RoleName[];
    active: boolean;
    email_verified: boolean;
    is_self: boolean;
    can: {
        update: boolean;
        updateStatus: boolean;
        delete: boolean;
    };
};

export type EditableUser = {
    id: number;
    name: string;
    email: string;
    roles: RoleName[];
    active: boolean;
    is_self: boolean;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    from: number | null;
    to: number | null;
    total: number;
};
