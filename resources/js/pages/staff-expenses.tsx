import { Head, usePage } from '@inertiajs/react';
import {
    index,
    store,
    payAll,
} from '@/actions/App/Http/Controllers/StaffExpenseController';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form-field';
import { Pagination } from '@/components/pagination';
import { Form } from '@/components/protected-form';
import { TransactionReview } from '@/components/transaction-review';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/hooks/use-format';
import { useTranslation } from '@/hooks/use-translation';
import type { Paginated } from '@/types/customer';

type StaffExpense = {
    id: number;
    amount_minor: number;
    reason: string;
    spent_on: string;
    paid_at: string | null;
    user: { id: number; name: string };
    payer: { id: number; name: string } | null;
};

export default function StaffExpenses({
    expenses,
    outstandingMinor,
    requestKey,
    today,
}: {
    expenses: Paginated<StaffExpense>;
    outstandingMinor: number;
    requestKey: string;
    today: string;
}) {
    const { t } = useTranslation();
    const { money, date } = useFormat();
    const { auth } = usePage().props;

    return (
        <>
            <Head title={t('Staff Expenses')} />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold">
                        {t('Staff Expenses')}
                    </h1>
                    {auth.canManageBilling && (
                        <Form
                            {...payAll.form()}
                            confirmation={
                                <TransactionReview
                                    action="Pay all staff expenses"
                                    details={{
                                        'Awaiting reimbursement':
                                            money(outstandingMinor),
                                    }}
                                    note="Marks all unpaid staff expenses as reimbursed and retains their history."
                                />
                            }
                        >
                            {({ processing }) => (
                                <Button
                                    disabled={
                                        processing || outstandingMinor <= 0
                                    }
                                >
                                    {t('Pay all staff expenses')}
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
                <section className="space-y-2 rounded-xl border p-5">
                    <h2 className="text-sm text-muted-foreground">
                        {t('Unreimbursed expenses')}
                    </h2>
                    <p className="text-2xl font-semibold">
                        <bdi>{money(outstandingMinor)}</bdi>
                    </p>
                </section>
                <section className="space-y-4 rounded-xl border p-5">
                    <h2 className="font-semibold">{t('Add staff expense')}</h2>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Record company expenses you paid personally. They remain outstanding until reimbursed.',
                        )}
                    </p>
                    <Form key={requestKey} {...store.form()} resetOnSuccess>
                        {({ errors, processing }) => (
                            <div className="space-y-4">
                                <input
                                    type="hidden"
                                    name="request_key"
                                    value={requestKey}
                                />
                                <div className="grid gap-5 sm:grid-cols-2">
                                    <FormField
                                        name="amount"
                                        label="Amount in SYP"
                                        description="Enter a positive amount in new SYP with up to two decimal places."
                                        inputMode="decimal"
                                        required
                                        error={errors.amount}
                                        dir="ltr"
                                    />
                                    <FormField
                                        name="spent_on"
                                        label="Date"
                                        description="The date you paid the company expense."
                                        type="date"
                                        defaultValue={today}
                                        max={today}
                                        required
                                        error={errors.spent_on}
                                    />
                                    <div className="sm:col-span-2">
                                        <FormField
                                            name="reason"
                                            label="Reason"
                                            description="Describe what you paid for the company."
                                            required
                                            maxLength={2000}
                                            error={errors.reason}
                                            dir="auto"
                                        />
                                    </div>
                                </div>
                                <Button disabled={processing}>
                                    {t('Save expense')}
                                </Button>
                            </div>
                        )}
                    </Form>
                </section>
                <div className="overflow-auto rounded-lg border">
                    <table className="w-full text-sm tabular-nums">
                        <thead className="bg-muted">
                            <tr>
                                {[
                                    'Staff member',
                                    'Amount in SYP',
                                    'Reason',
                                    'Date',
                                    'Status',
                                    'Reimbursed on',
                                    'Paid by',
                                ].map((label) => (
                                    <th
                                        key={label}
                                        className="p-3 text-start whitespace-nowrap"
                                    >
                                        {t(label)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {expenses.data.map((expense) => (
                                <tr key={expense.id} className="border-t">
                                    <td className="p-3">
                                        <bdi>{expense.user.name}</bdi>
                                    </td>
                                    <td className="p-3 whitespace-nowrap">
                                        <bdi>{money(expense.amount_minor)}</bdi>
                                    </td>
                                    <td className="max-w-md min-w-48 p-3 break-words whitespace-pre-wrap">
                                        <bdi>{expense.reason}</bdi>
                                    </td>
                                    <td className="p-3 whitespace-nowrap">
                                        {date(expense.spent_on)}
                                    </td>
                                    <td className="p-3">
                                        <Badge
                                            variant={
                                                expense.paid_at
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {t(
                                                expense.paid_at
                                                    ? 'Reimbursed'
                                                    : 'Awaiting reimbursement',
                                            )}
                                        </Badge>
                                    </td>
                                    <td className="p-3 whitespace-nowrap">
                                        {date(expense.paid_at)}
                                    </td>
                                    <td className="p-3">
                                        <bdi>{expense.payer?.name ?? '—'}</bdi>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!expenses.data.length && (
                        <EmptyState message="No staff expenses found." />
                    )}
                </div>
                <Pagination page={expenses} />
            </div>
        </>
    );
}

StaffExpenses.layout = {
    breadcrumbs: [{ title: 'Staff Expenses', href: index() }],
};
