import { Head, Link, useHttp, usePage } from '@inertiajs/react';
import { Form } from '@/components/protected-form';
import { show as receipt } from '@/actions/App/Http/Controllers/ReceiptController';
import {
    edit,
    index,
    issue,
    replace,
    previewReplacement,
    cancel,
    show,
} from '@/actions/App/Http/Controllers/InvoiceController';
import { FormField } from '@/components/form-field';
import { InvoiceAmounts } from '@/components/invoice-amounts';
import { StatusBadge } from '@/components/status-badge';
import { TransactionReview, textField } from '@/components/transaction-review';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { useFormat } from '@/hooks/use-format';
import type { Invoice } from '@/types/billing';
export default function InvoiceDetails({
    invoice,
    allocatedMinor,
}: {
    invoice: Invoice;
    allocatedMinor: number;
}) {
    const { t } = useTranslation();
    const { date, money } = useFormat();
    const { auth, demoMode } = usePage().props;
    const replacementReview = useHttp<
        { current_reading: string; reason: string },
        { total_minor: number }
    >({ current_reading: '', reason: '' });
    return (
        <>
            <Head
                title={
                    invoice.number ||
                    t(invoice.status === 'void' ? 'Cancelled draft' : 'Draft')
                }
            />
            <div className="max-w-4xl space-y-6 p-6">
                <div className="flex flex-wrap justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            <bdi>
                                {invoice.number ||
                                    `${t(invoice.status === 'void' ? 'Cancelled draft' : 'Draft')} #${invoice.id}`}
                            </bdi>
                        </h1>
                        <p>
                            <StatusBadge status={invoice.status} /> ·{' '}
                            {t(invoice.billing_cycle)} ·{' '}
                            <bdi>
                                {date(invoice.period_start)} –{' '}
                                {date(invoice.period_end)}
                            </bdi>
                        </p>
                    </div>
                    {auth.canManageBilling && invoice.status === 'draft' && (
                        <Button asChild variant="outline">
                            <Link href={edit(invoice.id)}>
                                {t('Edit draft')}
                            </Link>
                        </Button>
                    )}
                </div>
                <div className="space-y-2">
                    <h2 className="text-lg font-medium">
                        <bdi>{invoice.customer_snapshot.name}</bdi>
                    </h2>
                    <p>
                        <bdi>{invoice.customer_snapshot.address}</bdi>
                    </p>
                    <p>
                        {t('Reading date')}: {date(invoice.reading_on)} ·{' '}
                        {t('Due date')}: {date(invoice.due_on)}
                    </p>
                </div>
                {invoice.void_reason && (
                    <div className="space-y-2 rounded-lg border border-destructive/30 p-4">
                        <p>
                            {t(
                                'This invoice is cancelled and has no amount payable.',
                            )}
                        </p>
                        <p>
                            {t('Cancellation reason')}: {invoice.void_reason}
                        </p>
                    </div>
                )}
                {invoice.replaces_invoice_id && (
                    <Link
                        className="underline"
                        href={show(invoice.replaces_invoice_id)}
                    >
                        {t('View original invoice')}
                    </Link>
                )}
                {invoice.issued_at !== null && (
                    <Button asChild variant="outline">
                        <Link href={receipt(invoice.id)}>
                            {t('Print preview')}
                        </Link>
                    </Button>
                )}
                <InvoiceAmounts invoice={invoice} />
                <p className="text-sm leading-6 text-muted-foreground">
                    {t(`invoiceScope.${invoice.status}`)}
                </p>
                <p>
                    {t('Payment status')}:{' '}
                    {t(
                        invoice.status === 'void'
                            ? 'void'
                            : invoice.status === 'draft'
                              ? 'Not issued'
                              : allocatedMinor >= invoice.total_minor
                                ? 'Paid'
                                : allocatedMinor > 0
                                  ? 'Partially paid'
                                  : 'Unpaid',
                    )}{' '}
                    · {t('Allocated invoice payments')}:{' '}
                    <bdi>{money(allocatedMinor)}</bdi>
                </p>
                {auth.canManageBilling && invoice.status === 'draft' && (
                    <Form
                        {...issue.form(invoice.id)}
                        confirmation={
                            <TransactionReview
                                action="Issue invoice"
                                details={{
                                    Customer: `${invoice.customer_snapshot.code} · ${invoice.customer_snapshot.name}`,
                                    'Billing period': `${date(invoice.period_start)} – ${date(invoice.period_end)}`,
                                    Total: money(invoice.total_minor),
                                }}
                                note="Issuing freezes this invoice. Corrections require a replacement."
                            />
                        }
                    >
                        {({ errors, processing }) => (
                            <div className="space-y-3">
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'Issuing freezes this invoice. Corrections require a replacement.',
                                    )}
                                </p>
                                <InputError
                                    message={
                                        errors.invoice ||
                                        errors.period_start ||
                                        errors.current_reading ||
                                        errors.customer_id
                                    }
                                />
                                <Button disabled={processing}>
                                    {t('Issue invoice')}
                                </Button>
                            </div>
                        )}
                    </Form>
                )}
                {!demoMode &&
                    auth.canManageBilling &&
                    invoice.status === 'issued' && (
                        <details className="rounded-lg border p-4">
                            <summary className="cursor-pointer font-medium">
                                {t('Make a correction')}
                            </summary>
                            <p className="my-3 text-sm text-muted-foreground">
                                {t(
                                    'Only the latest invoice can be corrected. Original rates and discounts are retained.',
                                )}
                            </p>
                            <Form
                                {...replace.form(invoice.id)}
                                confirmation={async (data) => {
                                    replacementReview.transform(() => ({
                                        current_reading: textField(
                                            data,
                                            'current_reading',
                                        ),
                                        reason: textField(data, 'reason'),
                                    }));
                                    const result = await replacementReview.post(
                                        previewReplacement.url(invoice.id),
                                    );
                                    return (
                                        <TransactionReview
                                            action="Make a correction"
                                            details={{
                                                Customer: `${invoice.customer_snapshot.code} · ${invoice.customer_snapshot.name}`,
                                                'Billing period': `${date(invoice.period_start)} – ${date(invoice.period_end)}`,
                                                'polish.Original invoice total':
                                                    money(invoice.total_minor),
                                                Total: money(
                                                    result.total_minor,
                                                ),
                                                'Corrected reading': textField(
                                                    data,
                                                    'current_reading',
                                                ),
                                                Reason: textField(
                                                    data,
                                                    'reason',
                                                ),
                                            }}
                                            note="polish.Replacement review note"
                                        />
                                    );
                                }}
                            >
                                {({ errors, processing }) => (
                                    <div className="space-y-4">
                                        <FormField
                                            name="current_reading"
                                            label="Corrected reading"
                                            defaultValue={
                                                invoice.calculation
                                                    .current_reading
                                            }
                                            required
                                            error={
                                                errors.current_reading ??
                                                replacementReview.errors
                                                    .current_reading
                                            }
                                        />
                                        <FormField
                                            name="reason"
                                            label="Reason"
                                            required
                                            error={
                                                errors.reason ??
                                                replacementReview.errors.reason
                                            }
                                        />
                                        <InputError message={errors.invoice} />
                                        <Button
                                            variant="destructive"
                                            disabled={processing}
                                        >
                                            {t('Make a correction')}
                                        </Button>
                                    </div>
                                )}
                            </Form>
                        </details>
                    )}
                {!demoMode &&
                    auth.canManageBilling &&
                    invoice.status !== 'void' && (
                        <details className="rounded-lg border border-destructive/30 p-4">
                            <summary className="cursor-pointer font-medium">
                                {t('Cancel invoice')}
                            </summary>
                            <p className="my-3 text-sm text-muted-foreground">
                                {t(
                                    invoice.status === 'draft'
                                        ? 'Cancellation of a draft removes it from active billing without changing the balance.'
                                        : 'Cancellation removes the charge. Payments remain as credit or cover other open invoices. Only the latest issued invoice can be cancelled.',
                                )}
                            </p>
                            <Form
                                {...cancel.form(invoice.id)}
                                confirmation={(data) => (
                                    <TransactionReview
                                        action="Cancel invoice"
                                        details={{
                                            Customer: `${invoice.customer_snapshot.code} · ${invoice.customer_snapshot.name}`,
                                            'Billing period': `${date(invoice.period_start)} – ${date(invoice.period_end)}`,
                                            Total: money(invoice.total_minor),
                                            Reason: textField(data, 'reason'),
                                        }}
                                        note={
                                            invoice.status === 'draft'
                                                ? 'Cancellation of a draft removes it from active billing without changing the balance.'
                                                : 'Cancellation removes the charge. Payments remain as credit or cover other open invoices. Only the latest issued invoice can be cancelled.'
                                        }
                                    />
                                )}
                            >
                                {({ errors, processing }) => (
                                    <div className="space-y-4">
                                        <FormField
                                            id="cancellation_reason"
                                            name="reason"
                                            label="Cancellation reason"
                                            required
                                            error={errors.reason}
                                        />
                                        <InputError message={errors.invoice} />
                                        <Button
                                            variant="destructive"
                                            disabled={processing}
                                        >
                                            {t('Cancel invoice')}
                                        </Button>
                                    </div>
                                )}
                            </Form>
                        </details>
                    )}
            </div>
        </>
    );
}
InvoiceDetails.layout = { breadcrumbs: [{ title: 'Invoices', href: index() }] };
