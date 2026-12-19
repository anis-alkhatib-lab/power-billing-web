import { Head, Link, usePage } from '@inertiajs/react';
import { Form } from '@/components/protected-form';
import {
    index,
    reverse,
} from '@/actions/App/Http/Controllers/PaymentController';
import { show as invoiceShow } from '@/actions/App/Http/Controllers/InvoiceController';
import { FormField } from '@/components/form-field';
import { TransactionReview, textField } from '@/components/transaction-review';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/hooks/use-format';
import { useTranslation } from '@/hooks/use-translation';
import type { Payment } from '@/types/payment';
export default function PaymentDetails({
    payment,
    availableCreditMinor,
}: {
    payment: Payment;
    availableCreditMinor: number;
}) {
    const { t } = useTranslation();
    const { money, date } = useFormat();
    const { auth, demoMode } = usePage().props;
    return (
        <>
            <Head title={payment.number} />
            <div className="max-w-3xl space-y-6 p-6">
                <h1 className="text-2xl font-semibold">{payment.number}</h1>
                <p>
                    <bdi>{payment.customer.name}</bdi> ·{' '}
                    {date(payment.received_on)}
                </p>
                <dl className="grid gap-4 rounded-lg border p-5">
                    <div>
                        <dt>{t('Amount')}</dt>
                        <dd>
                            <bdi>
                                {money(payment.amount_minor, payment.currency)}
                            </bdi>
                        </dd>
                    </div>
                    {payment.exchange_rate && (
                        <div>
                            <dt>{t('SYP per 1 USD')}</dt>
                            <dd>
                                <bdi>{payment.exchange_rate}</bdi>
                            </dd>
                        </div>
                    )}
                    <div>
                        <dt>{t('SYP')}</dt>
                        <dd>
                            <bdi>{money(payment.syp_minor)}</bdi>
                        </dd>
                    </div>
                    <div>
                        <dt>{t('Notes')}</dt>
                        <dd>{payment.notes || '—'}</dd>
                    </div>
                    <div>
                        <dt>{t('Available receipt credit')}</dt>
                        <dd>
                            <bdi>{money(availableCreditMinor)}</bdi>
                        </dd>
                    </div>
                </dl>
                {payment.reversal && (
                    <p className="rounded-lg border p-4">
                        {t('Reversed')}: {payment.reversal.reason} ·{' '}
                        {date(payment.reversal.created_at)}
                    </p>
                )}
                <section className="space-y-3">
                    <h2 className="font-semibold">{t('Allocations')}</h2>
                    {payment.allocations?.map((a) => (
                        <div
                            key={a.id}
                            className="flex justify-between border-b pb-3"
                        >
                            <Link
                                href={invoiceShow(a.invoice.id)}
                                className="underline"
                            >
                                {a.invoice.number}
                            </Link>
                            <span>
                                <bdi>{money(a.amount_minor)}</bdi>{' '}
                                {payment.reversal
                                    ? t('Reversed')
                                    : a.invoice.status === 'void'
                                      ? t('Released allocation')
                                      : t('Allocated invoice payments')}
                            </span>
                        </div>
                    ))}
                    {!payment.allocations?.length &&
                        availableCreditMinor > 0 && (
                            <p>{t('Held as customer credit.')}</p>
                        )}
                </section>
                {!demoMode && auth.canManageBilling && !payment.reversal && (
                    <Form
                        {...reverse.form(payment.id)}
                        confirmation={(data) => (
                            <TransactionReview
                                action="Reverse payment"
                                details={{
                                    Customer: `${payment.customer.code} · ${payment.customer.name}`,
                                    'Receipt number': payment.number,
                                    'Payment date': date(payment.received_on),
                                    Amount: money(
                                        payment.amount_minor,
                                        payment.currency,
                                    ),
                                    SYP: money(payment.syp_minor),
                                    Reason: textField(data, 'reason'),
                                }}
                                note="polish.Reversal review note"
                            />
                        )}
                    >
                        {({ errors, processing }) => (
                            <div className="space-y-4 rounded-lg border p-5">
                                <h2 className="font-semibold">
                                    {t('Reverse payment')}
                                </h2>
                                <FormField
                                    name="reason"
                                    label="Reason"
                                    required
                                    error={errors.reason}
                                />
                                <InputError message={errors.payment} />
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    {t('Reverse payment')}
                                </Button>
                            </div>
                        )}
                    </Form>
                )}
            </div>
        </>
    );
}
PaymentDetails.layout = { breadcrumbs: [{ title: 'Payments', href: index() }] };
