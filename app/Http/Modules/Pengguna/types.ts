import type { RoleName } from '@/types';

export type RoleOption = {
    value: RoleName;
    label: string;
};

export type UserRow = {
    id: string;
    name: string;
    email: string;
    /** Username Sianida; hanya akun SSO. */
    username: string | null;
    /** Akun SSO Sianida (kata sandi dikelola Sianida). */
    sianida: boolean;
    roles: RoleName[];
    active: boolean;
    /** ISO 8601; terisi bila akun sudah dihapus (soft delete). */
    deleted_at: string | null;
    email_verified: boolean;
    is_self: boolean;
    can: {
        update: boolean;
        updateStatus: boolean;
        delete: boolean;
        restore: boolean;
    };
};

export type EditableUser = {
    id: string;
    name: string;
    email: string;
    username: string | null;
    sianida: boolean;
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
