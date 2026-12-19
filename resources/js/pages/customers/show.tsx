import {
    show as invoiceShow,
    create as createInvoice,
} from '@/actions/App/Http/Controllers/InvoiceController';
import { create as createPayment } from '@/actions/App/Http/Controllers/PaymentController';
import { useFormat } from '@/hooks/use-format';
import type { Invoice } from '@/types/billing';
import { Head, Link, usePage } from '@inertiajs/react';
import { edit, index } from '@/actions/App/Http/Controllers/CustomerController';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import type { AuditEvent, Customer, Paginated } from '@/types/customer';

export default function CustomerDetails({
    customer,
    history,
    balanceMinor,
    invoices,
}: {
    customer: Customer;
    history: Paginated<AuditEvent>;
    balanceMinor: number;
    invoices: Paginated<Invoice>;
}) {
    const { money } = useFormat();
    const { t, locale } = useTranslation();
    const { auth, regional } = usePage().props;
    const date = (value: string | null) =>
        value
            ? new Intl.DateTimeFormat(locale, {
                  timeZone: regional.timezone,
                  dateStyle: 'medium',
              }).format(new Date(value))
            : '—';
    const number = (value: string) =>
        new Intl.NumberFormat(locale, { maximumFractionDigits: 6 }).format(
            Number(value),
        );
    const timestamp = (value: string) =>
        new Intl.DateTimeFormat(locale, {
            timeZone: regional.timezone,
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(new Date(value));
    const details: [string, string | null][] = [
        ['Customer code', customer.code],
        ['Category', t(customer.category)],
        ['Service address', customer.address],
        ['Phone', customer.phone],
        ['Area', customer.area],
        ['Meter reference', customer.meter_reference],
        ['Shop name', customer.shop_name],
        ['Subscribed amperes', number(customer.amperes)],
        [
            'Energy rate',
            customer.energy_rate === null
                ? t('Settings tariff')
                : number(customer.energy_rate),
        ],
        [
            'Ampere rate',
            customer.ampere_rate === null
                ? t('Settings tariff')
                : number(customer.ampere_rate),
        ],
        ['Service start date', date(customer.service_started_on)],
        ['Opening meter reading', number(customer.opening_reading)],
        ['Opening reading date', date(customer.opening_reading_on)],
        ['Discount type', t(customer.discount_type)],
        [
            customer.discount_type === 'percentage'
                ? 'Discount (%)'
                : 'Discount (SYP)',
            number(customer.discount_value),
        ],
        ['Notes', customer.notes],
    ];
    return (
        <>
            <Head title={customer.name} />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            <bdi>{customer.code}</bdi>
                        </p>
                        <h1 className="mt-1 text-2xl font-semibold">
                            <bdi>{customer.name}</bdi>
                        </h1>
                    </div>
                    <div className="flex items-center gap-3">
                        <Badge variant="secondary">{t(customer.status)}</Badge>
                        {auth.canManageBilling && (
                            <Button asChild>
                                <Link href={edit(customer.id)}>
                                    {t('Edit customer')}
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>
                <dl className="grid gap-6 rounded-xl border p-5 sm:grid-cols-2 lg:grid-cols-3">
                    {details.map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-sm text-muted-foreground">
                                {t(label)}
                            </dt>
                            <dd className="mt-1 break-words whitespace-pre-wrap">
                                <bdi>{value || '—'}</bdi>
                            </dd>
                        </div>
                    ))}
                </dl>
                <section className="space-y-4 rounded-xl border p-5">
                    <h2 className="font-semibold">{t('Account balance')}</h2>
                    <p className="text-2xl">
                        <bdi>{money(balanceMinor)}</bdi>
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {t('A negative balance is customer credit.')}
                    </p>
                    <p className="text-sm leading-6 text-muted-foreground">
                        {t('invoiceScope.Customer balance')}
                    </p>
                    {auth.canManageBilling && (
                        <div className="flex flex-wrap gap-3">
                            <Button asChild>
                                <Link
                                    href={createInvoice({
                                        query: { customer_id: customer.id },
                                    })}
                                >
                                    {t('New invoice')}
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link
                                    href={createPayment({
                                        query: { customer_id: customer.id },
                                    })}
                                >
                                    {t('Record payment')}
                                </Link>
                            </Button>
                        </div>
                    )}
                </section>
                <section className="space-y-4">
                    <h2 className="text-lg font-semibold">
                        {t('Meter and invoice history')}
                    </h2>
                    <div className="overflow-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    {[
                                        'Invoice number',
                                        'Billing period',
                                        'Previous reading',
                                        'Current reading',
                                        'Status',
                                        'Invoice amount',
                                    ].map((x) => (
                                        <th key={x} className="p-3 text-start">
                                            {t(x)}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {invoices.data.map((i) => (
                                    <tr key={i.id} className="border-t">
                                        <td className="p-3">
                                            <Link
                                                className="underline"
                                                href={invoiceShow(i.id)}
                                            >
                                                {i.number ||
                                                    `${t(i.status === 'void' ? 'Cancelled draft' : 'Draft')} #${i.id}`}
                                            </Link>
                                        </td>
                                        <td className="p-3">
                                            <p>{t(i.billing_cycle)}</p>
                                            <bdi>
                                                {date(i.period_start)} –{' '}
                                                {date(i.period_end)}
                                            </bdi>
                                        </td>
                                        <td className="p-3">
                                            {number(
                                                i.calculation.previous_reading,
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {number(
                                                i.calculation.current_reading,
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge status={i.status} />
                                        </td>
                                        <td className="p-3">
                                            <bdi>{money(i.total_minor)}</bdi>
                                            {i.status !== 'issued' && (
                                                <p className="text-xs text-muted-foreground">
                                                    {t(
                                                        'Excluded from balances',
                                                    )}
                                                </p>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {!invoices.data.length && (
                            <p className="p-4">{t('No invoices found.')}</p>
                        )}
                    </div>
                    <Pagination page={invoices} pageName="invoices_page" />
                </section>
                <section className="space-y-4">
                    <h2 className="text-lg font-semibold">
                        {t('Customer history')}
                    </h2>
                    <div className="divide-y rounded-xl border">
                        {history.data.length === 0 && (
                            <p className="p-4 text-muted-foreground">
                                {t('No changes recorded.')}
                            </p>
                        )}
                        {history.data.map((event) => (
                            <div
                                key={event.id}
                                className="flex flex-wrap justify-between gap-2 p-4"
                            >
                                <p>
                                    {t(event.action)} ·{' '}
                                    <bdi>{event.actor_name}</bdi>
                                </p>
                                <time className="text-sm text-muted-foreground">
                                    {timestamp(event.created_at)}
                                </time>
                            </div>
                        ))}
                    </div>
                    <Pagination page={history} />
                </section>
            </div>
        </>
    );
}
CustomerDetails.layout = {
    breadcrumbs: [{ title: 'Customers', href: index() }],
};
