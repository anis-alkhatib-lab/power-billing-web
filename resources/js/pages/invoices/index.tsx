import { StatusBadge } from '@/components/status-badge';
import { InvoiceStatusSummary } from '@/components/invoice-status-summary';
import { EmptyState } from '@/components/empty-state';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    create,
    index,
    show,
} from '@/actions/App/Http/Controllers/InvoiceController';
import { FormField, SelectField } from '@/components/form-field';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { useFormat } from '@/hooks/use-format';
import {
    invoiceFilterQuery,
    type InvoiceListFilters,
} from '@/lib/list-filters';
import type { Invoice, CustomerOption, InvoiceSummary } from '@/types/billing';
import type { Paginated } from '@/types/customer';
export default function Invoices({
    invoices,
    customers,
    filters,
    invoiceSummary,
}: {
    invoices: Paginated<Invoice>;
    customers: CustomerOption[];
    filters: Record<string, string>;
    invoiceSummary: InvoiceSummary;
}) {
    const { t } = useTranslation();
    const { money, date } = useFormat();
    const { auth } = usePage().props;
    const form = useForm<InvoiceListFilters>({
        customer_id: String(filters.customer_id || 'all'),
        billing_cycle: filters.billing_cycle || 'all',
        status: filters.status || 'all',
        from: filters.from || '',
        to: filters.to || '',
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform(invoiceFilterQuery);
        form.get(index.url(), {
            preserveState: 'errors',
            preserveScroll: true,
        });
    }
    return (
        <>
            <Head title={t('Invoices')} />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex justify-between">
                    <h1 className="text-2xl font-semibold">{t('Invoices')}</h1>
                    {auth.canManageBilling && (
                        <Button asChild>
                            <Link href={create()}>{t('New invoice')}</Link>
                        </Button>
                    )}
                </div>
                <form
                    onSubmit={submit}
                    aria-label={t('Invoice filters')}
                    className="space-y-4 rounded-lg border p-4"
                >
                    <div className="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <SelectField
                            name="customer_id"
                            label="Customer"
                            description="help.Customer filter"
                            value={form.data.customer_id}
                            controlled
                            onValueChange={(value) =>
                                form.setData('customer_id', value)
                            }
                            error={form.errors.customer_id}
                            options={[
                                'all',
                                ...customers.map((c) => ({
                                    value: String(c.id),
                                    label: `${c.code} · ${c.name}`,
                                })),
                            ]}
                        />
                        <SelectField
                            name="billing_cycle"
                            label="Billing cycle"
                            description="help.Billing cycle filter"
                            value={form.data.billing_cycle}
                            controlled
                            onValueChange={(value) =>
                                form.setData('billing_cycle', value)
                            }
                            error={form.errors.billing_cycle}
                            options={['all', 'weekly', 'monthly']}
                        />
                        <SelectField
                            name="status"
                            label="Status"
                            description="help.Invoice status filter"
                            value={form.data.status}
                            controlled
                            onValueChange={(value) =>
                                form.setData('status', value)
                            }
                            error={form.errors.status}
                            options={['all', 'draft', 'issued', 'void']}
                        />
                        <FormField
                            name="from"
                            label="From date"
                            description="help.Reading from date"
                            type="date"
                            value={form.data.from}
                            onChange={(event) =>
                                form.setData('from', event.target.value)
                            }
                            error={form.errors.from}
                        />
                        <FormField
                            name="to"
                            label="To date"
                            description="help.Reading to date"
                            type="date"
                            value={form.data.to}
                            onChange={(event) =>
                                form.setData('to', event.target.value)
                            }
                            error={form.errors.to}
                        />
                    </div>
                    <div className="flex justify-end border-t pt-4">
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={form.processing}
                        >
                            {t('Filter')}
                        </Button>
                    </div>
                </form>
                <InvoiceStatusSummary summary={invoiceSummary} />
                <p className="text-sm leading-6 text-muted-foreground">
                    {t('invoiceScope.Register')}
                </p>
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm tabular-nums">
                        <thead className="bg-muted">
                            <tr>
                                {[
                                    'Invoice number',
                                    'Customer',
                                    'Billing period',
                                    'Status',
                                    'Invoice amount',
                                ].map((x) => (
                                    <th
                                        key={x}
                                        className={`p-3 whitespace-nowrap ${x === 'Invoice amount' ? 'text-end' : 'text-start'}`}
                                    >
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
                                            href={show(i.id)}
                                            className="underline"
                                        >
                                            <bdi>
                                                {i.number ||
                                                    `${t(i.status === 'void' ? 'Cancelled draft' : 'Draft')} #${i.id}`}
                                            </bdi>
                                        </Link>
                                    </td>
                                    <td className="p-3">
                                        <bdi>{i.customer_snapshot.name}</bdi>
                                    </td>
                                    <td className="p-3">
                                        <p>{t(i.billing_cycle)}</p>
                                        <bdi>
                                            {date(i.period_start)} –{' '}
                                            {date(i.period_end)}
                                        </bdi>
                                    </td>
                                    <td className="p-3">
                                        <StatusBadge status={i.status} />
                                    </td>
                                    <td className="p-3 text-end whitespace-nowrap">
                                        <bdi>{money(i.total_minor)}</bdi>
                                        {i.status !== 'issued' && (
                                            <p className="text-xs text-muted-foreground">
                                                {t('Excluded from balances')}
                                            </p>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!invoices.data.length && (
                        <EmptyState message="No invoices found." />
                    )}
                </div>
                <Pagination page={invoices} />
            </div>
        </>
    );
}
Invoices.layout = { breadcrumbs: [{ title: 'Invoices', href: index() }] };
