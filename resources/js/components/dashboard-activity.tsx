import { useTranslation } from '@/hooks/use-translation';
import { useFormat } from '@/hooks/use-format';
import type { ActivityStats } from '@/types/dashboard';
import type { InvoiceSummary } from '@/types/billing';

export function DashboardActivity({
    stats,
    invoiceSummary,
}: {
    stats: ActivityStats;
    invoiceSummary: InvoiceSummary;
}) {
    const { t } = useTranslation();
    const { money, number } = useFormat();
    const groups = [
        {
            label: 'Profit',
            value: stats.overallProfitMinor,
            fields: [
                ['Invoice revenue', stats.issuedMinor],
                ['Expenses incurred', stats.incurredExpensesMinor],
            ] as const,
        },
        {
            label: 'Net cash movement',
            value: stats.netCashMinor,
            fields: [
                ['Payments received', stats.receivedMinor],
                ['Expenses reimbursed', stats.paidExpensesMinor],
            ] as const,
        },
    ];
    const counts = [
        { label: 'New customers', value: stats.newCustomers },
        { label: 'Issued invoice count', value: invoiceSummary.issued.count },
        {
            label: 'Draft invoice count',
            value: invoiceSummary.draft.count,
            amount: invoiceSummary.draft.total_minor,
            amountLabel: 'Draft invoice amount',
        },
        {
            label: 'Cancelled invoice count',
            value: invoiceSummary.void.count,
            amount: invoiceSummary.void.total_minor,
            amountLabel: 'Cancelled invoice amount',
        },
    ];

    return (
        <div className="space-y-4">
            <div className="grid gap-4 md:grid-cols-2">
                {groups.map((group) => (
                    <div
                        key={group.label}
                        className="min-w-0 rounded-2xl border bg-card p-5 md:p-6"
                    >
                        <p className="text-sm text-muted-foreground">
                            {t(group.label)}
                        </p>
                        <p className="mt-2 text-2xl font-semibold tracking-tight lg:text-3xl">
                            <bdi>{money(group.value)}</bdi>
                        </p>
                        <dl className="mt-5 space-y-2 border-t pt-4 text-sm">
                            {group.fields.map(([label, value]) => (
                                <div
                                    key={label}
                                    className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1"
                                >
                                    <dt className="text-muted-foreground">
                                        {t(label)}
                                    </dt>
                                    <dd className="font-medium">
                                        <bdi>{money(value)}</bdi>
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                ))}
            </div>
            <dl className="grid grid-cols-2 gap-x-5 gap-y-4 rounded-2xl border bg-card px-5 py-4 sm:grid-cols-4 md:px-6">
                {counts.map((item) => (
                    <div key={item.label} className="min-w-0">
                        <dt className="text-xs text-muted-foreground">
                            {t(item.label)}
                        </dt>
                        <dd className="mt-1 text-xl font-semibold">
                            <bdi>{number(item.value)}</bdi>
                        </dd>
                        {item.amount !== undefined && (
                            <dd className="mt-0.5 text-xs text-muted-foreground">
                                <span className="sr-only">
                                    {t(item.amountLabel)}:{' '}
                                </span>
                                <bdi>{money(item.amount)}</bdi>
                            </dd>
                        )}
                    </div>
                ))}
            </dl>
        </div>
    );
}
