import { Head, Link, router, useRemember } from '@inertiajs/react';
import { Form } from '@/components/protected-form';
import { CustomerPicker } from '@/components/customer-picker';
import {
    index,
    show,
    store,
    update,
    create,
} from '@/actions/App/Http/Controllers/InvoiceController';
import { FormField, SelectField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import type { Invoice, CustomerOption } from '@/types/billing';
export default function InvoiceForm({
    invoice,
    customers,
    customerId,
    lastReading = null,
    defaults,
}: {
    invoice: Invoice | null;
    customers: CustomerOption[];
    customerId: number;
    lastReading?: string | null;
    defaults: { weeklyStart: string; monthlyStart: string; end: string };
}) {
    const { t } = useTranslation();
    const title = invoice ? 'Edit draft' : 'New invoice';
    const [cycle, setCycle] = useRemember(
        invoice?.billing_cycle || 'weekly',
        `invoice:${invoice?.id ?? customerId}:cycle`,
    );
    const [start, setStart] = useRemember(
        invoice?.period_start || defaults.weeklyStart,
        `invoice:${invoice?.id ?? customerId}:start`,
    );
    return (
        <>
            <Head title={t(title)} />
            <div className="max-w-3xl space-y-6 p-6">
                <h1 className="text-2xl font-semibold">{t(title)}</h1>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Charges are rounded half up to two decimals. Discounts apply to both charges.',
                    )}
                </p>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Subscription charge = subscribed amperes × tariff rate for each weekly or monthly invoice, with no prorating. Review the dates before issuing.',
                    )}
                </p>
                <Form {...(invoice ? update.form(invoice.id) : store.form())}>
                    {({ errors, processing }) => (
                        <div className="grid gap-5 rounded-xl border p-5">
                            <CustomerPicker
                                customers={customers}
                                navigate={!invoice}
                                value={String(
                                    customerId || customers[0]?.id || '',
                                )}
                                error={errors.customer_id}
                                onValueChange={(value) => {
                                    if (
                                        !invoice &&
                                        Number(value) !== customerId
                                    ) {
                                        router.get(
                                            create.url({
                                                query: { customer_id: value },
                                            }),
                                            {},
                                            { preserveState: false },
                                        );
                                    }
                                }}
                            />
                            <SelectField
                                name="billing_cycle"
                                required
                                label="Billing cycle"
                                value={cycle}
                                options={['weekly', 'monthly']}
                                onValueChange={(value) => {
                                    setCycle(
                                        value === 'monthly'
                                            ? 'monthly'
                                            : 'weekly',
                                    );
                                    if (!invoice) {
                                        setStart(
                                            value === 'monthly'
                                                ? defaults.monthlyStart
                                                : defaults.weeklyStart,
                                        );
                                    }
                                }}
                                error={errors.billing_cycle}
                            />
                            <FormField
                                name="period_start"
                                label="Period start"
                                type="date"
                                value={start}
                                onChange={(event) =>
                                    setStart(event.target.value)
                                }
                                required
                                error={errors.period_start}
                            />
                            <FormField
                                name="period_end"
                                label="Period end"
                                type="date"
                                defaultValue={
                                    invoice?.period_end || defaults.end
                                }
                                required
                                error={errors.period_end}
                            />
                            <FormField
                                name="reading_on"
                                label="Reading date"
                                type="date"
                                defaultValue={
                                    invoice?.reading_on || defaults.end
                                }
                                required
                                error={errors.reading_on}
                            />
                            {!invoice && (
                                <FormField
                                    id="last_reading"
                                    label="Last meter reading"
                                    value={lastReading ?? ''}
                                    readOnly
                                    dir="ltr"
                                    className="bg-muted"
                                />
                            )}
                            <FormField
                                name="current_reading"
                                label="Current reading"
                                inputMode="decimal"
                                dir="ltr"
                                defaultValue={
                                    invoice?.calculation.current_reading
                                }
                                required
                                error={errors.current_reading}
                            />
                            <InputError message={errors.invoice} />
                            <div className="flex gap-3">
                                <Button
                                    disabled={processing || !customers.length}
                                >
                                    {t('Save and review draft')}
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link
                                        href={
                                            invoice ? show(invoice.id) : index()
                                        }
                                    >
                                        {t('Cancel')}
                                    </Link>
                                </Button>
                            </div>
                        </div>
                    )}
                </Form>
            </div>
        </>
    );
}
InvoiceForm.layout = { breadcrumbs: [{ title: 'Invoices', href: index() }] };
