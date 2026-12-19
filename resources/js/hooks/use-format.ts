import { usePage } from '@inertiajs/react';
import { useTranslation } from './use-translation';
export function useFormat() {
    const { locale } = useTranslation();
    const { regional } = usePage().props;
    return {
        money: (minor: number, currency = 'SYP') =>
            new Intl.NumberFormat(locale, {
                style: 'currency',
                currency,
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            }).format(minor / 100),
        number: (value: string | number) =>
            new Intl.NumberFormat(locale, { maximumFractionDigits: 3 }).format(
                Number(value),
            ),
        month: (value: string) =>
            new Intl.DateTimeFormat(locale, {
                month: 'short',
                year: 'numeric',
                timeZone: 'UTC',
            }).format(new Date(value)),
        date: (value: string | null) =>
            value
                ? new Intl.DateTimeFormat(locale, {
                      dateStyle: 'medium',
                      timeZone: value.length === 10 ? 'UTC' : regional.timezone,
                  }).format(new Date(value))
                : '—',
    };
}
