import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            demoMode: boolean;
            locale: 'ar' | 'en';
            direction: 'rtl' | 'ltr';
            translations: Record<string, string>;
            regional: { timezone: string; currency: string };
            auth: Auth;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
