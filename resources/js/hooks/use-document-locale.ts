import { useEffect } from 'react';
import { useTranslation } from '@/hooks/use-translation';

export function useDocumentLocale() {
    const { locale, direction } = useTranslation();
    useEffect(() => {
        document.documentElement.lang = locale;
        document.documentElement.dir = direction;
    }, [locale, direction]);
}
