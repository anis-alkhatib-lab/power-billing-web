import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    exportMethod,
    preview as previewMethod,
    store,
    template,
} from '@/actions/App/Http/Controllers/CsvTransferController';
import { FormField, SelectField } from '@/components/form-field';
import { Form } from '@/components/protected-form';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { useFormat } from '@/hooks/use-format';
import { index as customers } from '@/routes/customers';
import { index as invoices } from '@/routes/invoices';

type Column = { name: string; description: string };
type TransferType = 'customers' | 'invoices';
type Schema = { required: Column[]; optional: Column[] };
type Preview = {
    type: TransferType;
    token: string;
    count: number;
    errorCount: number;
    errors: string[];
    sample: { record: number; data: Record<string, string | number> }[];
};

export default function CsvTransfer({
    schemas,
    preview,
    result,
}: {
    schemas: Record<TransferType, Schema>;
    preview: Preview | null;
    result: { type: TransferType; count: number } | null;
}) {
    const { t } = useTranslation();
    const { money, number } = useFormat();
    const { auth } = usePage().props;
    const [type, setType] = useState<TransferType>(
        preview?.type ?? 'customers',
    );
    const [hasFile, setHasFile] = useState(false);
    const schema = schemas[type];
    const visiblePreview = preview?.type === type && !hasFile ? preview : null;
    const labels: Record<string, string> = {
        name: 'Name',
        address: 'Address',
        amperes: 'Subscribed amperes',
        discount_value: 'Discount',
        discount_type: 'Discount type',
        opening_reading: 'Opening reading',
        category: 'Category',
        status: 'Status',
        billing_cycle: 'Billing cycle',
        period_start: 'Period start',
        period_end: 'Period end',
        total_minor: 'Total',
        customer_code: 'Customer code',
        current_reading: 'Current reading',
    };
    return (
        <>
            <Head title={t('csv.Import / export')} />
            <div className="max-w-6xl space-y-6 p-4 md:p-6">
                <div className="space-y-2">
                    <h1 className="text-2xl font-semibold">
                        {t('csv.Import / export')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t('csv.Introduction')}
                    </p>
                </div>
                {result && (
                    <section
                        role="status"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-600/30 bg-emerald-500/5 p-5"
                    >
                        <p>
                            {t('polish.Last import')}: {number(result.count)} ·{' '}
                            {t(
                                result.type === 'customers'
                                    ? 'Customers'
                                    : 'Draft invoices',
                            )}
                        </p>
                        <Button asChild variant="outline">
                            <Link
                                href={
                                    result.type === 'customers'
                                        ? customers()
                                        : invoices({
                                              query: { status: 'draft' },
                                          })
                                }
                            >
                                {t(
                                    result.type === 'customers'
                                        ? 'Customers'
                                        : 'Draft invoices',
                                )}
                            </Link>
                        </Button>
                    </section>
                )}
                <div className="max-w-md">
                    <SelectField
                        controlled
                        name="transfer_type"
                        label="csv.Record type"
                        value={type}
                        options={[
                            { value: 'customers', label: t('Customers') },
                            { value: 'invoices', label: t('Invoices') },
                        ]}
                        onValueChange={(value) => {
                            if (
                                !hasFile ||
                                window.confirm(
                                    t('polish.Leave without saving?'),
                                )
                            ) {
                                setType(value as TransferType);
                                setHasFile(false);
                            }
                        }}
                    />
                </div>
                <div className="grid items-start gap-6 lg:grid-cols-2">
                    <section className="space-y-4 rounded-xl border p-5">
                        <h2 className="text-lg font-semibold">
                            {t('csv.Export CSV')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t(`csv.Export ${type}`)}
                        </p>
                        <Button asChild variant="outline">
                            <a href={exportMethod.url({ query: { type } })}>
                                {t('csv.Download CSV')}
                            </a>
                        </Button>
                    </section>
                    {auth.canManageBilling && (
                        <section className="space-y-4 rounded-xl border p-5">
                            <h2 className="text-lg font-semibold">
                                {t('csv.Import CSV')}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {t(`csv.Import ${type}`)}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {t('polish.CSV preview help')}
                            </p>
                            <Form
                                key={type}
                                {...previewMethod.form()}
                                encType="multipart/form-data"
                                resetOnSuccess
                                onSuccess={() => setHasFile(false)}
                            >
                                {({ errors, processing }) => (
                                    <div className="space-y-4">
                                        <input
                                            type="hidden"
                                            name="type"
                                            value={type}
                                        />
                                        <FormField
                                            name="csv_file"
                                            label="csv.CSV file"
                                            type="file"
                                            accept=".csv,text/csv"
                                            required
                                            error={errors.csv_file}
                                            onChange={() => setHasFile(true)}
                                        />
                                        <InputError message={errors.type} />
                                        <Button disabled={processing}>
                                            {t(
                                                processing
                                                    ? 'polish.Validating...'
                                                    : 'polish.Preview and validate',
                                            )}
                                        </Button>
                                    </div>
                                )}
                            </Form>
                        </section>
                    )}
                </div>
                {auth.canManageBilling && visiblePreview && (
                    <section className="space-y-4 rounded-xl border p-5">
                        <h2 className="text-lg font-semibold">
                            {t('polish.Import preview')}
                        </h2>
                        <p className="text-sm">
                            {t('polish.Records')}:{' '}
                            {number(visiblePreview.count)} ·{' '}
                            {t('polish.Invalid records')}:{' '}
                            {number(visiblePreview.errorCount)}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {t('polish.Preview limits')}
                        </p>
                        {!!visiblePreview.errors.length && (
                            <div
                                role="alert"
                                className="rounded-lg border border-destructive/30 bg-destructive/5 p-4"
                            >
                                <p className="mb-2 font-medium">
                                    {t('polish.Fix the file and preview again')}
                                </p>
                                <ul className="list-inside list-disc space-y-1 text-sm">
                                    {visiblePreview.errors.map(
                                        (error, index) => (
                                            <li key={index}>{error}</li>
                                        ),
                                    )}
                                </ul>
                            </div>
                        )}
                        {!!visiblePreview.sample.length && (
                            <div className="overflow-auto rounded-lg border">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted">
                                        <tr>
                                            <th className="p-3 text-start">
                                                {t('polish.CSV record')}
                                            </th>
                                            {Object.keys(
                                                visiblePreview.sample[0].data,
                                            ).map((key) => (
                                                <th
                                                    key={key}
                                                    className="p-3 text-start whitespace-nowrap"
                                                >
                                                    {t(labels[key] ?? key)}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {visiblePreview.sample.map((row) => (
                                            <tr
                                                key={row.record}
                                                className="border-t"
                                            >
                                                <td className="p-3 tabular-nums">
                                                    {row.record}
                                                </td>
                                                {Object.entries(row.data).map(
                                                    ([key, value]) => (
                                                        <td
                                                            key={key}
                                                            className="max-w-sm p-3"
                                                        >
                                                            <bdi>
                                                                {key ===
                                                                'total_minor'
                                                                    ? money(
                                                                          Number(
                                                                              value,
                                                                          ),
                                                                      )
                                                                    : [
                                                                            'status',
                                                                            'billing_cycle',
                                                                            'category',
                                                                            'discount_type',
                                                                        ].includes(
                                                                            key,
                                                                        )
                                                                      ? t(
                                                                            String(
                                                                                value,
                                                                            ),
                                                                        )
                                                                      : value}
                                                            </bdi>
                                                        </td>
                                                    ),
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        {visiblePreview.errorCount === 0 && (
                            <Form {...store.form()}>
                                {({ errors, processing }) => (
                                    <div className="space-y-4">
                                        <input
                                            type="hidden"
                                            name="type"
                                            value={type}
                                        />
                                        <input
                                            type="hidden"
                                            name="token"
                                            value={visiblePreview.token}
                                        />
                                        <label className="flex items-start gap-3 text-sm">
                                            <input
                                                type="checkbox"
                                                name="confirm_import"
                                                value="1"
                                                required
                                                aria-describedby="import-confirm-help"
                                                className="mt-1"
                                            />
                                            {t('csv.Confirm import')}
                                            <span
                                                aria-hidden="true"
                                                className="text-red-600 dark:text-red-400"
                                            >
                                                *
                                            </span>
                                        </label>
                                        <p
                                            id="import-confirm-help"
                                            className="text-[0.8125rem] leading-5 text-muted-foreground"
                                        >
                                            {t('csv.help.Confirm import')}
                                        </p>
                                        <InputError message={errors.token} />
                                        <InputError message={errors.csv_file} />
                                        <InputError
                                            message={errors.confirm_import}
                                        />
                                        <Button disabled={processing}>
                                            {t(
                                                processing
                                                    ? 'csv.Importing...'
                                                    : 'csv.Import CSV',
                                            )}
                                        </Button>
                                    </div>
                                )}
                            </Form>
                        )}
                    </section>
                )}
                <section className="space-y-5 rounded-xl border p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-lg font-semibold">
                            {t('csv.CSV requirements')}
                        </h2>
                        <Button asChild variant="outline">
                            <a href={template.url({ query: { type } })}>
                                {t('csv.Download template')}
                            </a>
                        </Button>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {t('csv.File format')}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {t(`csv.Defaults ${type}`)}
                    </p>
                    {(['required', 'optional'] as const).map((group) => (
                        <div key={group} className="space-y-4">
                            <h3 className="font-medium">
                                {t(
                                    group === 'required'
                                        ? 'csv.Required columns'
                                        : 'csv.Optional columns',
                                )}
                            </h3>
                            <dl className="grid gap-4 sm:grid-cols-2">
                                {schema[group].map((column) => (
                                    <div
                                        key={column.name}
                                        className="space-y-1"
                                    >
                                        <dt>
                                            <code
                                                dir="ltr"
                                                className="text-sm font-medium"
                                            >
                                                {column.name}
                                            </code>
                                        </dt>
                                        <dd className="text-[0.8125rem] leading-5 text-muted-foreground">
                                            {column.description}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    ))}
                    <p className="text-[0.8125rem] leading-5 text-muted-foreground">
                        {t('csv.Export metadata')}
                    </p>
                </section>
            </div>
        </>
    );
}
