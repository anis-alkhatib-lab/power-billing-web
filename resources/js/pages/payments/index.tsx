import { StatusBadge } from '@/components/status-badge';
import { EmptyState } from '@/components/empty-state';
import { Form } from '@/components/protected-form';
import { TransactionReview } from '@/components/transaction-review';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    index,
    create,
    show,
    payAll,
} from '@/actions/App/Http/Controllers/PaymentController';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { useFormat } from '@/hooks/use-format';
import type { Payment } from '@/types/payment';
import type { Paginated } from '@/types/customer';
export default function Payments({
    payments,
    outstandingMinor,
}: {
    payments: Paginated<Payment>;
    outstandingMinor: number;
}) {
    const { t } = useTranslation();
    const { money, date } = useFormat();
    const { auth } = usePage().props;
    return (
        <>
            <Head title={t('Payments')} />
            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold">{t('Payments')}</h1>
                    {auth.canManageBilling && (
                        <div className="flex flex-wrap items-center gap-3">
                            <Form
                                {...payAll.form()}
                                confirmation={
                                    <TransactionReview
                                        action="Pay all outstanding invoices"
                                        details={{
                                            'Outstanding invoice balance':
                                                money(outstandingMinor),
                                            Currency: 'SYP',
                                        }}
                                        note="Records SYP payments for every remaining invoice balance after using customer credit."
                                    />
                                }
                            >
                                {({ processing }) => (
                                    <Button
                                        variant="outline"
                                        disabled={
                                            processing || outstandingMinor <= 0
                                        }
                                    >
                                        {t('Pay all outstanding invoices')}
                                    </Button>
                                )}
                            </Form>
                            <Button asChild>
                                <Link href={create()}>
                                    {t('Record payment')}
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>
                <p className="text-sm text-muted-foreground">
                    {t('Outstanding invoice balance')}:{' '}
                    <bdi>{money(outstandingMinor)}</bdi>
                </p>
                <div className="overflow-auto rounded-lg border">
                    <table className="w-full text-sm tabular-nums">
                        <thead className="bg-muted">
                            <tr>
                                {[
                                    'Receipt number',
                                    'Customer',
                                    'Date',
                                    'Amount',
                                    'SYP',
                                    'Status',
                                ].map((x) => (
                                    <th
                                        key={x}
                                        className={`p-3 whitespace-nowrap ${['Amount', 'SYP'].includes(x) ? 'text-end' : 'text-start'}`}
                                    >
                                        {t(x)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {payments.data.map((p) => (
                                <tr key={p.id} className="border-t">
                                    <td className="p-3">
                                        <Link
                                            className="underline"
                                            href={show(p.id)}
                                        >
                                            {p.number}
                                        </Link>
                                    </td>
                                    <td className="p-3">
                                        <bdi>{p.customer.name}</bdi>
                                    </td>
                                    <td className="p-3">
                                        {date(p.received_on)}
                                    </td>
                                    <td className="p-3 text-end whitespace-nowrap">
                                        <bdi>
                                            {money(p.amount_minor, p.currency)}
                                        </bdi>
                                    </td>
                                    <td className="p-3 text-end whitespace-nowrap">
                                        <bdi>{money(p.syp_minor)}</bdi>
                                    </td>
                                    <td className="p-3">
                                        <StatusBadge
                                            status={
                                                p.reversal
                                                    ? 'Reversed'
                                                    : 'Recorded'
                                            }
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!payments.data.length && (
                        <EmptyState message="No payments found." />
                    )}
                </div>
                <Pagination page={payments} />
            </div>
        </>
    );
}
Payments.layout = { breadcrumbs: [{ title: 'Payments', href: index() }] };
