import { Head, useRemember } from '@inertiajs/react';
import { Form } from '@/components/protected-form';
import { CustomerPicker } from '@/components/customer-picker';
import { index, store } from '@/actions/App/Http/Controllers/PaymentController';
import { FormField, SelectField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import type { CustomerOption } from '@/types/billing';
export default function PaymentForm({
    customers,
    customerId,
    requestKey,
}: {
    customers: CustomerOption[];
    customerId: number;
    requestKey: string;
}) {
    const { t } = useTranslation();
    const [currency, setCurrency] = useRemember('SYP', 'payment:currency');
    return (
        <>
            <Head title={t('Record payment')} />
            <div className="max-w-3xl space-y-6 p-6">
                <h1 className="text-2xl font-semibold">
                    {t('Record payment')}
                </h1>
                <p>
                    {t(
                        'Payments apply to oldest unpaid invoices. Excess remains as credit and applies to future invoices.',
                    )}
                </p>
                <Form {...store.form()}>
                    {({ errors, processing }) => (
                        <div className="grid gap-5 rounded-lg border p-5">
                            <input
                                type="hidden"
                                name="request_key"
                                value={requestKey}
                            />
                            <CustomerPicker
                                customers={customers}
                                value={String(
                                    customerId || customers[0]?.id || '',
                                )}
                                error={errors.customer_id}
                            />
                            <SelectField
                                name="currency"
                                required
                                label="Currency"
                                value={currency}
                                options={['SYP', 'USD']}
                                onValueChange={setCurrency}
                                error={errors.currency}
                            />
                            <FormField
                                name="amount"
                                label="Amount"
                                dir="ltr"
                                inputMode="decimal"
                                required
                                error={errors.amount}
                            />
                            {currency === 'USD' && (
                                <FormField
                                    name="exchange_rate"
                                    label="SYP per 1 USD"
                                    dir="ltr"
                                    inputMode="decimal"
                                    required
                                    error={errors.exchange_rate}
                                />
                            )}
                            <FormField
                                name="received_on"
                                label="Payment date"
                                type="date"
                                required
                                error={errors.received_on}
                            />
                            <FormField
                                name="notes"
                                label="Notes"
                                error={errors.notes}
                            />
                            <Button disabled={processing || !customers.length}>
                                {t('Record payment')}
                            </Button>
                        </div>
                    )}
                </Form>
            </div>
        </>
    );
}
PaymentForm.layout = { breadcrumbs: [{ title: 'Payments', href: index() }] };
