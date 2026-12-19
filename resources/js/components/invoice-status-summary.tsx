import { StatusBadge } from '@/components/status-badge';
import { useFormat } from '@/hooks/use-format';
import { useTranslation } from '@/hooks/use-translation';
import type { InvoiceSummary } from '@/types/billing';

export function InvoiceStatusSummary({
    summary,
    description = 'invoiceScope.Matching',
}: {
    summary: InvoiceSummary;
    description?: string;
}) {
    const { t } = useTranslation();
    const { money, number } = useFormat();

    return (
        <section className="space-y-3">
            <h2 className="font-semibold">{t('Invoice status breakdown')}</h2>
            <p className="text-sm leading-6 text-muted-foreground">
                {t(description)}
            </p>
            <div className="grid gap-3 md:grid-cols-3">
                {(['issued', 'void', 'draft'] as const).map((status) => (
                    <div
                        key={status}
                        className="space-y-3 rounded-lg border p-4"
                    >
                        <div className="flex items-center justify-between gap-3">
                            <StatusBadge status={status} />
                            <span className="text-sm">
                                {t('Invoice count')}:{' '}
                                {number(summary[status].count)}
                            </span>
                        </div>
                        <p className="text-xl font-semibold">
                            <bdi>{money(summary[status].total_minor)}</bdi>
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {t(
                                status === 'issued'
                                    ? 'Invoice revenue'
                                    : 'Invoice amount',
                            )}
                        </p>
                        <p className="text-xs leading-5 text-muted-foreground">
                            {t(`invoiceScope.${status}`)}
                        </p>
                    </div>
                ))}
            </div>
        </section>
    );
}
