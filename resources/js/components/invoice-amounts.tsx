import { useFormat } from '@/hooks/use-format';
import { useTranslation } from '@/hooks/use-translation';
import type { Invoice } from '@/types/billing';
export function InvoiceAmounts({ invoice }: { invoice: Invoice }) {
    const { t } = useTranslation();
    const { money, number } = useFormat();
    const c = invoice.calculation;
    const rows: [string, string][] = [
        ['Previous reading', number(c.previous_reading)],
        ['Current reading', number(c.current_reading)],
        ['Consumption (kWh)', number(c.consumption)],
        ['Energy rate (SYP)', c.energy_rate],
        ['Energy charge', money(c.energy_minor)],
        ['Subscribed amperes', number(c.amperes)],
        ['Ampere rate (SYP)', c.ampere_rate],
        ['Subscription charge', money(c.subscription_minor)],
        ['Discount', money(c.discount_minor)],
        [
            invoice.status === 'issued'
                ? 'Total due'
                : invoice.status === 'draft'
                  ? 'Draft amount (not payable)'
                  : 'Original invoice amount (cancelled)',
            money(c.total_minor),
        ],
    ];
    if (invoice.status === 'void') {
        rows.push(['Total due', money(0)]);
    }
    return (
        <dl className="divide-y rounded-lg border">
            {rows.map(([label, value]) => (
                <div
                    key={label}
                    className="flex justify-between gap-4 p-3 last:bg-muted/50 last:font-semibold"
                >
                    <dt>{t(label)}</dt>
                    <dd>
                        <bdi>{value}</bdi>
                    </dd>
                </div>
            ))}
        </dl>
    );
}
