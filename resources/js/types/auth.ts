export type User = {
    /** UUID v7. */
    id: string;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    /** Username Sianida; hanya akun SSO. */
    username?: string | null;
    /** Terisi = akun SSO Sianida (siswa/guru) (profil & kata sandi dikelola Sianida). */
    sianida_user_id?: string | null;
    nis?: string | null;
    nip?: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type RoleName = 'admin' | 'guru' | 'siswa';

export type Auth = {
    user: User;
    /** Hanya untuk tampilan; otorisasi sebenarnya ada di server. */
    roles: RoleName[];
    permissions: string[];
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
