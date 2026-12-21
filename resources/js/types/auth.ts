export type User = {
    id: number;
    name: string;
    employee_id?: string | null;
    email: string;
    position?: string | null;
    phone?: string | null;
    is_active?: boolean;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type AuthRole = {
    name: string;
    display_name: string;
    scope: 'global' | 'service_unit' | 'unit';
};

export type Auth = {
    user: User;
    /** Permission names granted by the user's roles. The server remains the authority. */
    permissions: string[];
    roles: AuthRole[];
    isSuperAdmin: boolean;
    hasGlobalAccess: boolean;
    /** Portal Pemantauan layout (kantor induk UP Kendari & Manager UL). */
    usesPortal: boolean;
    /** View-only account: saving, changing and deleting are refused by the server. */
    readOnly: boolean;
    /** Manager UL: a portal account that mengesahkan reports — simple review & approve home and menu. */
    reviewer: boolean;
    /** Persetujuan menu: how many things wait for the user's decision; null when the account approves nothing. */
    approvals?: number | null;
    /** Super Admin menu badge: number of open user feedback items awaiting follow-up. */
    openFeedbacks?: number | null;
    /** Pindah Akun: the Super Admin working as this user, with the minutes left. */
    impersonator?: { id: number; name: string; minutes_left: number } | null;
    /** A Super Admin who may switch to another account now. */
    canImpersonate?: boolean;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
