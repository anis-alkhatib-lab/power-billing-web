import { usePage } from '@inertiajs/react';

export function useTranslation() {
    const { locale, direction, translations } = usePage().props;
    return { locale, direction, t: (key: string) => translations[key] ?? key };
}
