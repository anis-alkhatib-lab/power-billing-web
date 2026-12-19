import { Head, Link, usePage, useRemember } from '@inertiajs/react';
import { Form } from '@/components/protected-form';
import {
    index,
    show,
    store,
    update,
} from '@/actions/App/Http/Controllers/CustomerController';
import { FormField, SelectField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import type { Customer } from '@/types/customer';

export default function CustomerForm({
    customer,
}: {
    customer: Customer | null;
}) {
    const { t } = useTranslation();
    const { demoMode } = usePage().props;
    const [discountType, setDiscountType] = useRemember<string>(
        customer?.discount_type ?? 'none',
        `customer:${customer?.id ?? 'new'}:discount`,
    );
    const title = customer ? 'Edit customer' : 'New customer';
    return (
        <>
            <Head title={t(title)} />
            <div className="max-w-5xl space-y-6 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">{t(title)}</h1>
                <Form
                    key={customer?.id ?? 'new'}
                    {...(customer ? update.form(customer.id) : store.form())}
                    transform={(data) => ({
                        ...data,
                        discount_value:
                            data.discount_type === 'none'
                                ? '0'
                                : data.discount_value,
                    })}
                >
                    {({ errors, processing }) => (
                        <div className="space-y-6">
                            <section className="grid gap-5 rounded-xl border p-5 sm:grid-cols-2">
                                <FormField
                                    name="code"
                                    label="Customer code"
                                    defaultValue={
                                        customer?.code ??
                                        t('Assigned automatically after saving')
                                    }
                                    disabled
                                    readOnly
                                    error={errors.code}
                                    dir="auto"
                                />
                                <FormField
                                    name="name"
                                    label="Name"
                                    defaultValue={customer?.name}
                                    required
                                    maxLength={255}
                                    error={errors.name}
                                    dir="auto"
                                />
                                <SelectField
                                    name="category"
                                    required
                                    label="Category"
                                    value={customer?.category ?? 'household'}
                                    options={['household', 'commercial']}
                                    error={errors.category}
                                />
                                <SelectField
                                    name="status"
                                    required
                                    label="Status"
                                    value={customer?.status ?? 'active'}
                                    options={
                                        demoMode &&
                                        customer?.status !== 'inactive'
                                            ? ['active']
                                            : ['active', 'inactive']
                                    }
                                    error={errors.status}
                                />
                                <div className="sm:col-span-2">
                                    <FormField
                                        name="address"
                                        label="Service address"
                                        defaultValue={customer?.address}
                                        required
                                        maxLength={2000}
                                        error={errors.address}
                                        dir="auto"
                                    />
                                </div>
                                <FormField
                                    name="phone"
                                    label="Phone"
                                    defaultValue={customer?.phone ?? ''}
                                    maxLength={50}
                                    error={errors.phone}
                                    dir="ltr"
                                />
                                <FormField
                                    name="area"
                                    label="Area"
                                    defaultValue={customer?.area ?? ''}
                                    maxLength={255}
                                    error={errors.area}
                                    dir="auto"
                                />
                                <FormField
                                    name="meter_reference"
                                    label="Meter reference"
                                    defaultValue={
                                        customer?.meter_reference ?? ''
                                    }
                                    maxLength={255}
                                    error={errors.meter_reference}
                                    dir="auto"
                                />
                                <FormField
                                    name="shop_name"
                                    label="Shop name"
                                    defaultValue={customer?.shop_name ?? ''}
                                    maxLength={255}
                                    error={errors.shop_name}
                                    dir="auto"
                                />
                            </section>
                            <section className="grid gap-5 rounded-xl border p-5 sm:grid-cols-2">
                                <FormField
                                    name="service_started_on"
                                    label="Service start date"
                                    type="date"
                                    defaultValue={
                                        customer?.service_started_on ?? ''
                                    }
                                    required={
                                        !customer ||
                                        customer.service_started_on !== null
                                    }
                                    error={errors.service_started_on}
                                />
                                <FormField
                                    name="amperes"
                                    label="Subscribed amperes"
                                    inputMode="decimal"
                                    defaultValue={customer?.amperes}
                                    required
                                    error={errors.amperes}
                                    dir="ltr"
                                />
                                <FormField
                                    name="opening_reading"
                                    label="Opening meter reading"
                                    inputMode="decimal"
                                    defaultValue={
                                        customer?.opening_reading ?? '0'
                                    }
                                    required
                                    error={errors.opening_reading}
                                    dir="ltr"
                                />
                                <FormField
                                    name="energy_rate"
                                    label="Energy rate"
                                    description="Leave blank to use the settings tariff. Zero overrides the tariff."
                                    inputMode="decimal"
                                    defaultValue={customer?.energy_rate ?? ''}
                                    error={errors.energy_rate}
                                    dir="ltr"
                                />
                                <FormField
                                    name="ampere_rate"
                                    label="Ampere rate"
                                    description="Leave blank to use the settings tariff. Zero overrides the tariff."
                                    inputMode="decimal"
                                    defaultValue={customer?.ampere_rate ?? ''}
                                    error={errors.ampere_rate}
                                    dir="ltr"
                                />
                                <FormField
                                    name="opening_reading_on"
                                    label="Opening reading date"
                                    type="date"
                                    defaultValue={
                                        customer?.opening_reading_on ?? ''
                                    }
                                    required={
                                        !customer ||
                                        customer.opening_reading_on !== null
                                    }
                                    error={errors.opening_reading_on}
                                />
                                <SelectField
                                    name="discount_type"
                                    required
                                    label="Discount type"
                                    value={customer?.discount_type ?? 'none'}
                                    options={['none', 'fixed', 'percentage']}
                                    onValueChange={setDiscountType}
                                    error={errors.discount_type}
                                />
                                <FormField
                                    name="discount_value"
                                    label={
                                        discountType === 'percentage'
                                            ? 'Discount (%)'
                                            : 'Discount (SYP)'
                                    }
                                    inputMode="decimal"
                                    defaultValue={
                                        customer?.discount_value ?? '0'
                                    }
                                    disabled={discountType === 'none'}
                                    required={discountType !== 'none'}
                                    error={errors.discount_value}
                                    dir="ltr"
                                />
                                <div className="sm:col-span-2">
                                    <FormField
                                        name="notes"
                                        label="Notes"
                                        defaultValue={customer?.notes ?? ''}
                                        maxLength={5000}
                                        error={errors.notes}
                                        dir="auto"
                                    />
                                </div>
                            </section>
                            <div className="flex gap-3">
                                <Button disabled={processing}>
                                    {t('Save customer')}
                                </Button>
                                <Button asChild variant="outline">
                                    <Link
                                        href={
                                            customer
                                                ? show(customer.id)
                                                : index()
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
CustomerForm.layout = { breadcrumbs: [{ title: 'Customers', href: index() }] };
