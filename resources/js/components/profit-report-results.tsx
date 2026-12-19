import { ReportDataTable } from '@/components/report-data-table';
import type { ReportTable } from '@/types/report';
import { useFormat } from '@/hooks/use-format';
import { useTranslation } from '@/hooks/use-translation';

export function ProfitReportResults({
    totals,
    tables,
    weekly,
}: {
    totals: Record<string, number>;
    tables: Record<string, ReportTable>;
    weekly: boolean;
}) {
    const { t } = useTranslation();
    const { money } = useFormat();
    const groups = [
        {
            id: 'profit',
            title: weekly ? 'Weekly profit' : 'Profit',
            description: 'profit.Billed explanation',
            fields: [
                ['issued_minor', 'Invoice revenue'],
                ['incurred_expenses_minor', 'Expenses incurred'],
                ['overall_profit_minor', 'Profit'],
            ],
        },
        {
            id: 'cash',
            title: weekly ? 'Weekly cash movement' : 'Cash movement',
            description: 'profit.Cash explanation',
            fields: [
                ['received_minor', 'Payments received'],
                ['paid_expenses_minor', 'Expenses reimbursed'],
                ['net_cash_minor', 'Net cash movement'],
            ],
        },
    ];

    return (
        <div className="space-y-8">
            {groups.map((group) => (
                <section key={group.title} className="space-y-4">
                    <div className="space-y-1">
                        <h2 className="text-lg font-semibold">
                            {t(group.title)}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t(group.description)}
                        </p>
                    </div>
                    <dl className="grid gap-3 sm:grid-cols-3">
                        {group.fields.map(([, label]) => (
                            <div
                                key={label}
                                className="rounded-lg border p-4 last:bg-muted/40"
                            >
                                <dt className="text-sm text-muted-foreground">
                                    {t(label)}
                                </dt>
                                <dd className="mt-2 text-xl font-semibold">
                                    <bdi>{money(totals[label] ?? 0)}</bdi>
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <ReportDataTable
                        table={tables[group.id]}
                        showTitle={false}
                    />
                </section>
            ))}
        </div>
    );
}
