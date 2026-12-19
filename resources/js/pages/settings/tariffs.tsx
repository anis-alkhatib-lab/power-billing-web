import { Head } from '@inertiajs/react';
import { Form } from '@/components/protected-form';
import { index, store } from '@/actions/App/Http/Controllers/TariffController';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { useFormat } from '@/hooks/use-format';
import type { Tariff } from '@/types/billing';
export default function Tariffs({ tariffs }: { tariffs: Tariff[] }) {
    const { t } = useTranslation();
    const { date } = useFormat();
    return (
        <>
            <Head title={t('Tariffs')} />
            <h1 className="text-2xl font-semibold">{t('Tariffs')}</h1>
            <p>
                {t(
                    'The tariff effective at the start of the billing period is used. Issued invoices never change.',
                )}
            </p>
            <Form {...store.form()} resetOnSuccess>
                {({ errors, processing }) => (
                    <div className="space-y-4">
                        <FormField
                            name="effective_on"
                            label="Effective from"
                            type="date"
                            required
                            error={errors.effective_on}
                        />
                        <FormField
                            name="energy_rate"
                            label="Energy rate (SYP)"
                            inputMode="decimal"
                            required
                            error={errors.energy_rate}
                        />
                        <FormField
                            name="ampere_rate"
                            label="Ampere rate (SYP)"
                            inputMode="decimal"
                            required
                            error={errors.ampere_rate}
                        />
                        <Button disabled={processing}>{t('Add tariff')}</Button>
                    </div>
                )}
            </Form>
            <div className="space-y-3">
                {tariffs.map((tariff) => (
                    <div key={tariff.id} className="rounded-lg border p-4">
                        <h2 className="font-medium">
                            {date(tariff.effective_on)}
                        </h2>
                        <p>
                            {t('Energy rate (SYP)')}:{' '}
                            <bdi>{tariff.energy_rate}</bdi>
                        </p>
                        <p>
                            {t('Ampere rate (SYP)')}:{' '}
                            <bdi>{tariff.ampere_rate}</bdi>
                        </p>
                    </div>
                ))}
            </div>
        </>
    );
}
Tariffs.layout = { breadcrumbs: [{ title: 'Tariffs', href: index() }] };
