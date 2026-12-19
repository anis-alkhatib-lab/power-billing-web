export type User = {
    id: number;
    name: string;
    email: string | null;
    username: string;
    role: 'owner' | 'accountant' | 'auditor';
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    canManageSettings: boolean;
    canManageBilling: boolean;
};
