import { Head } from '@inertiajs/react';
import { Form } from '@/components/protected-form';
import { update } from '@/actions/App/Http/Controllers/BusinessSettingController';
import { FormField, SelectField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { system } from '@/routes/settings';
type Settings = {
    company_name: string;
    company_address: string | null;
    company_phone: string | null;
    billing_language: string;
    timezone: string;
    currency: string;
    exchange_policy: string;
    invoice_prefix: string;
    receipt_prefix: string;
    due_days: number;
    next_invoice_number: number;
    next_receipt_number: number;
};
export default function System({ settings }: { settings: Settings }) {
    const { t } = useTranslation();
    return (
        <>
            <Head title={t('System settings')} />
            <h1 className="text-2xl font-semibold">{t('System settings')}</h1>
            <Form {...update.form()}>
                {({ errors, processing }) => (
                    <div className="space-y-4">
                        <FormField
                            name="company_name"
                            label="Company name"
                            defaultValue={settings.company_name}
                            required
                            error={errors.company_name}
                        />
                        <FormField
                            name="company_address"
                            label="Company address"
                            defaultValue={settings.company_address || ''}
                            error={errors.company_address}
                        />
                        <FormField
                            name="company_phone"
                            label="Phone"
                            defaultValue={settings.company_phone || ''}
                            error={errors.company_phone}
                        />
                        <SelectField
                            name="billing_language"
                            required
                            label="Invoice language"
                            value={settings.billing_language}
                            options={['ar', 'en', 'bilingual']}
                            error={errors.billing_language}
                        />
                        <FormField
                            name="timezone"
                            label="Timezone"
                            defaultValue={settings.timezone}
                            required
                            error={errors.timezone}
                        />
                        <SelectField
                            name="currency"
                            required
                            label="Primary currency"
                            value="SYP"
                            options={['SYP']}
                            error={errors.currency}
                        />
                        <SelectField
                            name="exchange_policy"
                            required
                            label="Exchange rate policy"
                            value="explicit"
                            options={['explicit']}
                            error={errors.exchange_policy}
                        />
                        <FormField
                            name="invoice_prefix"
                            label="Invoice prefix"
                            defaultValue={settings.invoice_prefix}
                            required
                            error={errors.invoice_prefix}
                        />
                        <FormField
                            name="receipt_prefix"
                            label="Receipt prefix"
                            defaultValue={settings.receipt_prefix}
                            required
                            error={errors.receipt_prefix}
                        />
                        <p className="text-sm text-muted-foreground">
                            {t('Next invoice number')}:{' '}
                            {settings.next_invoice_number} ·{' '}
                            {t('Next receipt number')}:{' '}
                            {settings.next_receipt_number}
                        </p>
                        <FormField
                            name="due_days"
                            label="Days until payment is due"
                            type="number"
                            min="0"
                            max="365"
                            defaultValue={settings.due_days}
                            required
                            error={errors.due_days}
                        />
                        <Button disabled={processing}>{t('Save')}</Button>
                    </div>
                )}
            </Form>
        </>
    );
}
System.layout = { breadcrumbs: [{ title: 'System settings', href: system() }] };
