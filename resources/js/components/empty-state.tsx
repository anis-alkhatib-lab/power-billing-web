import { useTranslation } from '@/hooks/use-translation';

export function EmptyState({ message }: { message: string }) {
    const { t } = useTranslation();
    return (
        <div className="space-y-2 px-6 py-10 text-center">
            <p className="font-medium">{t(message)}</p>
            <p className="text-sm text-muted-foreground">
                {t('polish.Empty state help')}
            </p>
        </div>
    );
}
