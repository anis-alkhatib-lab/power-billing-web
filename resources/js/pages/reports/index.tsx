import { ReportDataTable } from '@/components/report-data-table';
import type { ReportTable } from '@/types/report';
import { ProfitReportResults } from '@/components/profit-report-results';
import { InvoiceStatusSummary } from '@/components/invoice-status-summary';
import { CustomerPicker } from '@/components/customer-picker';
import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    index,
    exportMethod,
} from '@/actions/App/Http/Controllers/ReportController';
import { FormField, SelectField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { useFormat } from '@/hooks/use-format';
import type { CustomerOption, InvoiceSummary } from '@/types/billing';
import {
    initialReportFilters,
    reportHasCustomer,
    reportHasStatus,
    reportNeedsCustomer,
    reportNeedsPeriod,
    reportQuery,
    reportTypes,
    shiftReportWeek,
} from '@/lib/report-filters';
type Report = {
    tables: Record<string, ReportTable>;
    totals: Record<string, number>;
    notes: string[];
    invoiceSummary: InvoiceSummary | null;
    counts: Record<string, number>;
};
export default function Reports({
    report,
    filters,
    customers,
    users,
    currentWeekStart,
}: {
    report: Report;
    filters: Record<string, string>;
    customers: CustomerOption[];
    users: { id: number; name: string }[];
    currentWeekStart: string;
}) {
    const { t } = useTranslation();
    const { money, date, number } = useFormat();
    const form = useForm(initialReportFilters(filters));
    const { data, setData, errors, processing } = form;
    const type = data.type;
    const appliedType = filters.type || 'invoices';
    const isProfitReport = ['profit', 'weekly_profit'].includes(appliedType);
    const needsCustomer = reportNeedsCustomer(type);
    const needsPeriod = reportNeedsPeriod(type);
    const weekly = type === 'weekly_profit';
    function showWeek(start: string) {
        if (!shiftReportWeek(start, 0)) {
            return;
        }
        router.get(
            index.url(),
            { type: 'weekly_profit', from: start },
            {
                preserveState: false,
                preserveScroll: true,
            },
        );
    }
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform(reportQuery);
        form.get(index.url(), { preserveState: true, preserveScroll: true });
    }
    return (
        <>
            <Head title={t('Reports')} />
            <div className="space-y-6 p-6">
                <div className="flex justify-between gap-4">
                    <h1 className="text-2xl font-semibold">{t('Reports')}</h1>
                    <Button asChild variant="outline">
                        <a href={exportMethod.url({ query: filters })}>
                            {t('Export CSV')}
                        </a>
                    </Button>
                </div>
                <div
                    className="space-y-1"
                    aria-live="polite"
                    aria-atomic="true"
                >
                    <h2 className="font-semibold">{t(type)}</h2>
                    <p className="text-sm leading-6 text-muted-foreground">
                        {t(`report.${type}`)}
                    </p>
                </div>
                <form
                    onSubmit={submit}
                    className="space-y-4 rounded-lg border p-4"
                    aria-label={t('Report filters')}
                >
                    {form.hasErrors && (
                        <div
                            role="alert"
                            className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive"
                        >
                            {t('polish.Please correct these fields')}
                        </div>
                    )}
                    <div className="grid items-start gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <SelectField
                            name="type"
                            label="Report"
                            value={type}
                            controlled
                            options={[...reportTypes]}
                            onValueChange={(value) => {
                                if (value === 'weekly_profit') {
                                    showWeek(currentWeekStart);
                                    return;
                                }
                                setData('type', value);
                                form.clearErrors();
                            }}
                            error={errors.type}
                        />
                        {reportHasCustomer(type) && (
                            <CustomerPicker
                                customers={customers}
                                showDropdown
                                required={needsCustomer}
                                description={
                                    needsCustomer
                                        ? 'help.Required report customer'
                                        : 'help.Customer filter'
                                }
                                value={data.customer_id}
                                controlled
                                onValueChange={(value) =>
                                    setData('customer_id', value)
                                }
                                error={errors.customer_id}
                            />
                        )}
                        {type !== 'invoices_by_customer' && (
                            <>
                                <FormField
                                    name="from"
                                    label={weekly ? 'Week start' : 'From date'}
                                    description={
                                        weekly
                                            ? 'help.Week start'
                                            : [
                                                    'profit',
                                                    'top_customers',
                                                ].includes(type)
                                              ? 'help.Profit from date'
                                              : needsPeriod
                                                ? 'help.Period from date'
                                                : 'help.From date'
                                    }
                                    type="date"
                                    required={needsPeriod}
                                    value={data.from}
                                    onChange={(event) => {
                                        const from = event.target.value;
                                        setData({
                                            ...data,
                                            from,
                                            to: weekly
                                                ? shiftReportWeek(from, 6)
                                                : data.to,
                                        });
                                    }}
                                    error={errors.from}
                                />
                                <FormField
                                    name="to"
                                    label={weekly ? 'Week end' : 'To date'}
                                    description={
                                        weekly
                                            ? 'help.Week end'
                                            : [
                                                    'profit',
                                                    'top_customers',
                                                ].includes(type)
                                              ? 'help.Profit to date'
                                              : needsPeriod
                                                ? 'help.Period to date'
                                                : 'help.To date'
                                    }
                                    type="date"
                                    required={needsPeriod}
                                    value={data.to}
                                    readOnly={weekly}
                                    onChange={(event) =>
                                        setData('to', event.target.value)
                                    }
                                    error={errors.to}
                                />
                            </>
                        )}
                        {type === 'audit' && (
                            <>
                                <FormField
                                    name="action"
                                    label="Action code"
                                    value={data.action}
                                    onChange={(event) =>
                                        setData('action', event.target.value)
                                    }
                                    error={errors.action}
                                />
                                <SelectField
                                    name="user_id"
                                    label="User"
                                    value={data.user_id}
                                    controlled
                                    onValueChange={(value) =>
                                        setData('user_id', value)
                                    }
                                    options={[
                                        'all',
                                        ...users.map((u) => ({
                                            value: String(u.id),
                                            label: u.name,
                                        })),
                                    ]}
                                    error={errors.user_id}
                                />
                            </>
                        )}
                        {reportHasStatus(type) && (
                            <SelectField
                                name="status"
                                label="Status"
                                description="help.Invoice status filter"
                                value={data.status}
                                controlled
                                onValueChange={(value) =>
                                    setData('status', value)
                                }
                                options={['all', 'issued', 'void', 'draft']}
                                error={errors.status}
                            />
                        )}
                    </div>
                    {weekly && (
                        <div
                            className="flex flex-wrap gap-2"
                            aria-label={t('Week navigation')}
                        >
                            <Button
                                type="button"
                                variant="outline"
                                disabled={
                                    processing ||
                                    !shiftReportWeek(data.from, -7)
                                }
                                onClick={() =>
                                    showWeek(shiftReportWeek(data.from, -7))
                                }
                            >
                                {t('Previous week')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={processing}
                                onClick={() => showWeek(currentWeekStart)}
                            >
                                {t('This week')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={
                                    processing || !shiftReportWeek(data.from, 7)
                                }
                                onClick={() =>
                                    showWeek(shiftReportWeek(data.from, 7))
                                }
                            >
                                {t('Next week')}
                            </Button>
                        </div>
                    )}
                    <div className="flex justify-end border-t pt-4">
                        <Button type="submit" disabled={processing}>
                            {t('Filter')}
                        </Button>
                    </div>
                </form>
                <section
                    className="space-y-4"
                    aria-labelledby="report-summary-heading"
                >
                    <h2
                        id="report-summary-heading"
                        className="text-lg font-semibold"
                    >
                        {t('Report summary')} · {t(appliedType)}
                    </h2>
                    <dl className="flex flex-wrap gap-x-6 gap-y-3 rounded-lg border p-4 text-sm">
                        {Object.entries({
                            Report: t(appliedType),
                            ...(filters.customer_id
                                ? {
                                      Customer:
                                          customers.find(
                                              (customer) =>
                                                  String(customer.id) ===
                                                  String(filters.customer_id),
                                          )?.name || '—',
                                  }
                                : {}),
                            ...(filters.from
                                ? { 'From date': date(filters.from) }
                                : {}),
                            ...(filters.to
                                ? { 'To date': date(filters.to) }
                                : {}),
                            ...(filters.status
                                ? { Status: t(filters.status) }
                                : {}),
                            ...(filters.action
                                ? { 'Action code': filters.action }
                                : {}),
                            ...(filters.user_id
                                ? {
                                      User:
                                          users.find(
                                              (user) =>
                                                  String(user.id) ===
                                                  String(filters.user_id),
                                          )?.name || '—',
                                  }
                                : {}),
                        }).map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-muted-foreground">
                                    {t(label)}
                                </dt>
                                <dd className="mt-1 font-medium">
                                    <bdi>{value}</bdi>
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <div className="flex flex-wrap gap-4 text-sm">
                        {Object.entries(report.counts).map(([label, value]) => (
                            <p key={label}>
                                {t(label)}:{' '}
                                <bdi className="font-semibold">
                                    {number(value)}
                                </bdi>
                            </p>
                        ))}
                    </div>
                    {report.invoiceSummary && (
                        <InvoiceStatusSummary summary={report.invoiceSummary} />
                    )}
                    {report.notes.map((note) => (
                        <p
                            key={note}
                            className="text-sm leading-6 text-muted-foreground"
                        >
                            {t(note)}
                        </p>
                    ))}
                    {!isProfitReport && (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {Object.entries(report.totals).map(
                                ([label, value]) => (
                                    <div
                                        key={label}
                                        className="rounded-lg border p-4"
                                    >
                                        <p className="text-sm text-muted-foreground">
                                            {t(label)}
                                        </p>
                                        <p className="mt-2 text-xl font-semibold">
                                            <bdi>{money(value)}</bdi>
                                        </p>
                                    </div>
                                ),
                            )}
                        </div>
                    )}
                </section>
                {isProfitReport ? (
                    <ProfitReportResults
                        totals={report.totals}
                        tables={report.tables}
                        weekly={appliedType === 'weekly_profit'}
                    />
                ) : (
                    Object.entries(report.tables).map(([key, table]) => (
                        <ReportDataTable key={key} table={table} />
                    ))
                )}
            </div>
        </>
    );
}
Reports.layout = { breadcrumbs: [{ title: 'Reports', href: index() }] };
