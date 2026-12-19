import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';

export function StatusBadge({ status }: { status: string }) {
    const { t } = useTranslation();
    const positive = ['active', 'issued', 'Paid', 'Recorded'].includes(status);
    const negative = ['void', 'inactive', 'Reversed'].includes(status);
    return (
        <Badge
            variant="outline"
            className={
                positive
                    ? 'border-emerald-600/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                    : negative
                      ? 'border-destructive/30 bg-destructive/5 text-destructive'
                      : 'border-amber-600/30 bg-amber-500/10 text-amber-800 dark:text-amber-300'
            }
        >
            {t(status)}
        </Badge>
    );
}
