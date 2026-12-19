import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    CalendarDays,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    DatabaseBackup,
} from 'lucide-react';
import { DashboardActivity } from '@/components/dashboard-activity';
import {
    ProfitChart,
    type ChartView,
    type ProfitPeriod,
} from '@/components/profit-chart';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { useFormat } from '@/hooks/use-format';
import { dashboardQuery } from '@/lib/dashboard-filters';
import { shiftReportWeek } from '@/lib/report-filters';
import type { DashboardStats, WeeklyDashboard } from '@/types/dashboard';
import type { InvoiceSummary } from '@/types/billing';
import { dashboard } from '@/routes';
import { show as showCustomer } from '@/routes/customers';
import { index as reports } from '@/routes/reports';
import { index as backups } from '@/routes/backups';

type Props = {
    stats: DashboardStats;
    weekly: WeeklyDashboard;
    invoiceSummary: InvoiceSummary;
    filters: Record<string, string>;
    currentWeekStart: string;
    backupStatus: { lastCreatedAt: string | null; overdue: boolean } | null;
    chartPeriods: Record<ChartView, ProfitPeriod[]>;
    topCustomers: {
        customer_id: number;
        code: string;
        customer: string;
        invoice_count: number;
        revenue_minor: number;
    }[];
};

export default function Dashboard({
    stats,
    weekly,
    invoiceSummary,
    filters,
    currentWeekStart,
    backupStatus,
    chartPeriods,
    topCustomers,
}: Props) {
    const { t, direction } = useTranslation();
    const { money, number, date } = useFormat();
    const { auth } = usePage().props;
    const weekForm = useForm({ week_start: weekly.from });
    const datesForm = useForm({
        from: filters.from || '',
        to: filters.to || '',
    });
    const [chartView, setChartView] = useState<ChartView>('monthly');
    const [chartKind, setChartKind] = useState<'profit' | 'cash'>('profit');
    const previousWeek = shiftReportWeek(weekForm.data.week_start, -7);
    const nextWeek = shiftReportWeek(weekForm.data.week_start, 7);
    const weekEnd = shiftReportWeek(weekForm.data.week_start, 6);
    const flip = direction === 'rtl' ? 'rotate-180' : '';
    const rangeLabel =
        filters.from && filters.to
            ? date(filters.from) + ' – ' + date(filters.to)
            : filters.from
              ? t('From date') + ' · ' + date(filters.from)
              : filters.to
                ? t('To date') + ' · ' + date(filters.to)
                : t('All time');

    function showWeek(start: string) {
        weekForm.transform(() => dashboardQuery(start, filters));
        weekForm.get(dashboard.url(), {
            preserveState: 'errors',
            preserveScroll: true,
        });
    }
    function submitWeek(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        showWeek(weekForm.data.week_start);
    }
    function showDates(dates: { from?: string; to?: string }) {
        datesForm.transform(() => dashboardQuery(weekly.from, dates));
        datesForm.get(dashboard.url(), {
            preserveState: 'errors',
            preserveScroll: true,
        });
    }
    function submitDates(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        showDates(datesForm.data);
    }
    const positions = [
        { label: 'Active customers', value: number(stats.customers) },
        {
            label: 'Outstanding invoice balance',
            value: money(stats.outstandingMinor),
        },
        { label: 'Customer credit', value: money(stats.creditMinor) },
        {
            label: 'Unreimbursed expenses',
            value: money(stats.staffExpensesMinor),
        },
    ];
    return (
        <>
            <Head title={t('Dashboard')} />
            <div className="mx-auto max-w-7xl space-y-9 p-4 md:p-6 lg:space-y-10">
                <header className="flex items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {t('Dashboard')}
                    </h1>
                    <Button asChild variant="outline" size="sm">
                        <Link href={reports()}>{t('Reports')}</Link>
                    </Button>
                </header>
                <section
                    className="space-y-4"
                    aria-labelledby="weekly-dashboard-heading"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2
                                id="weekly-dashboard-heading"
                                className="flex items-center gap-2 text-lg font-semibold"
                            >
                                <CalendarDays
                                    className="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                {t('Weekly overview')}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                <bdi>
                                    {date(weekly.from)} – {date(weekly.to)}
                                </bdi>
                            </p>
                        </div>
                        <Button asChild variant="ghost" size="sm">
                            <Link
                                href={reports({
                                    query: {
                                        type: 'weekly_profit',
                                        from: weekly.from,
                                    },
                                })}
                            >
                                {t('View weekly report')}
                            </Link>
                        </Button>
                    </div>
                    <form
                        onSubmit={submitWeek}
                        aria-label={t('Billing week selector')}
                        className="flex flex-wrap items-end gap-3 rounded-xl bg-muted/40 px-4 py-3"
                    >
                        <div
                            className="flex h-9 items-center gap-1"
                            role="group"
                            aria-label={t('Week navigation')}
                        >
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={t('Previous week')}
                                title={t('Previous week')}
                                disabled={weekForm.processing || !previousWeek}
                                onClick={() => showWeek(previousWeek)}
                            >
                                <ChevronLeft
                                    aria-hidden="true"
                                    className={flip}
                                />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                disabled={weekForm.processing}
                                onClick={() => showWeek(currentWeekStart)}
                            >
                                {t('This week')}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={t('Next week')}
                                title={t('Next week')}
                                disabled={weekForm.processing || !nextWeek}
                                onClick={() => showWeek(nextWeek)}
                            >
                                <ChevronRight
                                    aria-hidden="true"
                                    className={flip}
                                />
                            </Button>
                        </div>
                        <div className="grid gap-1.5">
                            <Label
                                htmlFor="week_start"
                                className="text-xs text-muted-foreground"
                            >
                                {t('Week start')}
                            </Label>
                            <Input
                                id="week_start"
                                name="week_start"
                                type="date"
                                required
                                value={weekForm.data.week_start}
                                onChange={(event) =>
                                    weekForm.setData(
                                        'week_start',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={!!weekForm.errors.week_start}
                                aria-describedby="week_start-error"
                                className="w-40"
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <span className="text-xs text-muted-foreground">
                                {t('Week end')}
                            </span>
                            <span className="flex h-9 items-center text-sm">
                                <bdi>{weekEnd ? date(weekEnd) : '—'}</bdi>
                            </span>
                        </div>
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            className="h-9"
                            disabled={weekForm.processing}
                        >
                            {t('Apply')}
                        </Button>
                        {weekForm.errors.week_start && (
                            <div className="basis-full">
                                <InputError
                                    id="week_start-error"
                                    message={weekForm.errors.week_start}
                                />
                            </div>
                        )}
                    </form>
                    <DashboardActivity
                        stats={weekly.stats}
                        invoiceSummary={weekly.invoiceSummary}
                    />
                </section>
                <section
                    className="space-y-5 border-t pt-8"
                    aria-labelledby="general-dashboard-heading"
                >
                    <div>
                        <h2
                            id="general-dashboard-heading"
                            className="text-lg font-semibold"
                        >
                            {t('General overview')}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('dashboard.General overview help')}
                        </p>
                    </div>
                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h3 className="text-sm font-medium">
                                {t('Current position')}
                            </h3>
                            <p className="text-xs text-muted-foreground">
                                {t('All dates · up to now')}
                            </p>
                        </div>
                        <dl className="grid grid-cols-2 gap-x-5 gap-y-5 rounded-2xl border bg-card p-5 lg:grid-cols-4 lg:p-6">
                            {positions.map((item) => (
                                <div key={item.label} className="min-w-0">
                                    <dt className="text-xs text-muted-foreground">
                                        {t(item.label)}
                                    </dt>
                                    <dd className="mt-2 text-xl font-semibold tracking-tight">
                                        <bdi>{item.value}</bdi>
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                    <details className="group rounded-xl border bg-card">
                        <summary className="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm [&::-webkit-details-marker]:hidden">
                            <span className="font-medium">
                                {t('Activity')}{' '}
                                <span className="font-normal text-muted-foreground">
                                    · <bdi>{rangeLabel}</bdi>
                                </span>
                            </span>
                            <span className="flex items-center gap-2 text-xs text-muted-foreground">
                                {t('Date range')}
                                <ChevronDown
                                    aria-hidden="true"
                                    className="size-4 transition-transform group-open:rotate-180"
                                />
                            </span>
                        </summary>
                        <form
                            onSubmit={submitDates}
                            aria-label={t('General date range')}
                            className="flex flex-wrap items-end gap-3 border-t p-4"
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="from">{t('From date')}</Label>
                                <Input
                                    id="from"
                                    name="from"
                                    type="date"
                                    value={datesForm.data.from}
                                    onChange={(event) =>
                                        datesForm.setData(
                                            'from',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={!!datesForm.errors.from}
                                    aria-describedby="from-error"
                                    className="w-40"
                                />
                                <InputError
                                    id="from-error"
                                    message={datesForm.errors.from}
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="to">{t('To date')}</Label>
                                <Input
                                    id="to"
                                    name="to"
                                    type="date"
                                    value={datesForm.data.to}
                                    onChange={(event) =>
                                        datesForm.setData(
                                            'to',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={!!datesForm.errors.to}
                                    aria-describedby="to-error"
                                    className="w-40"
                                />
                                <InputError
                                    id="to-error"
                                    message={datesForm.errors.to}
                                />
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                className="h-9"
                                disabled={datesForm.processing}
                            >
                                {t('Apply')}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-9"
                                disabled={datesForm.processing}
                                onClick={() => showDates({})}
                            >
                                {t('All time')}
                            </Button>
                        </form>
                    </details>
                    <DashboardActivity
                        stats={stats}
                        invoiceSummary={invoiceSummary}
                    />
                    <div className="space-y-3">
                        <details className="group rounded-xl border">
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 p-4 text-sm font-medium [&::-webkit-details-marker]:hidden">
                                {t('Trends')}
                                <ChevronDown
                                    aria-hidden="true"
                                    className="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                                />
                            </summary>
                            <div className="space-y-4 border-t p-4 md:p-5">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div
                                        className="flex flex-wrap gap-1"
                                        role="group"
                                        aria-label={t('Chart metric')}
                                    >
                                        {(['profit', 'cash'] as const).map(
                                            (kind) => (
                                                <Button
                                                    key={kind}
                                                    type="button"
                                                    size="sm"
                                                    variant={
                                                        chartKind === kind
                                                            ? 'secondary'
                                                            : 'ghost'
                                                    }
                                                    aria-pressed={
                                                        chartKind === kind
                                                    }
                                                    onClick={() =>
                                                        setChartKind(kind)
                                                    }
                                                >
                                                    {t(
                                                        kind === 'profit'
                                                            ? 'Profit and expenses'
                                                            : 'Cash received and reimbursements',
                                                    )}
                                                </Button>
                                            ),
                                        )}
                                    </div>
                                    <div
                                        className="flex gap-1"
                                        role="group"
                                        aria-label={t('Chart view')}
                                    >
                                        {(
                                            [
                                                'monthly',
                                                'weekly',
                                                'daily',
                                            ] as const
                                        ).map((view) => (
                                            <Button
                                                key={view}
                                                type="button"
                                                size="sm"
                                                variant={
                                                    chartView === view
                                                        ? 'secondary'
                                                        : 'ghost'
                                                }
                                                aria-pressed={
                                                    chartView === view
                                                }
                                                onClick={() =>
                                                    setChartView(view)
                                                }
                                            >
                                                {t(view)}
                                            </Button>
                                        ))}
                                    </div>
                                </div>
                                <ProfitChart
                                    key={chartKind}
                                    periods={chartPeriods[chartView]}
                                    view={chartView}
                                    cashFlow={chartKind === 'cash'}
                                />
                                {filters.from && filters.to && (
                                    <Button asChild variant="outline" size="sm">
                                        <Link
                                            href={reports({
                                                query: {
                                                    type: 'profit',
                                                    from: filters.from,
                                                    to: filters.to,
                                                },
                                            })}
                                        >
                                            {t('Profit report')}
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </details>
                        <details className="group rounded-xl border">
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 p-4 text-sm font-medium [&::-webkit-details-marker]:hidden">
                                {t('Top 10 customers')}
                                <ChevronDown
                                    aria-hidden="true"
                                    className="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                                />
                            </summary>
                            <div className="space-y-4 border-t p-4 md:p-5">
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm tabular-nums">
                                        <thead>
                                            <tr className="border-b">
                                                {[
                                                    'Rank',
                                                    'Customer',
                                                    'Issued invoice count',
                                                    'Invoice revenue',
                                                ].map((label) => (
                                                    <th
                                                        key={label}
                                                        className="px-2 py-3 text-start text-xs font-medium text-muted-foreground"
                                                    >
                                                        {t(label)}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {topCustomers.map(
                                                (customer, index) => (
                                                    <tr
                                                        key={
                                                            customer.customer_id
                                                        }
                                                        className="border-b last:border-0"
                                                    >
                                                        <td className="px-2 py-3 text-muted-foreground">
                                                            {number(index + 1)}
                                                        </td>
                                                        <td className="px-2 py-3">
                                                            <Link
                                                                href={showCustomer(
                                                                    customer.customer_id,
                                                                )}
                                                                className="font-medium hover:underline"
                                                            >
                                                                <bdi>
                                                                    {
                                                                        customer.code
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        customer.customer
                                                                    }
                                                                </bdi>
                                                            </Link>
                                                        </td>
                                                        <td className="px-2 py-3">
                                                            {number(
                                                                customer.invoice_count,
                                                            )}
                                                        </td>
                                                        <td className="px-2 py-3 whitespace-nowrap">
                                                            <bdi>
                                                                {money(
                                                                    customer.revenue_minor,
                                                                )}
                                                            </bdi>
                                                        </td>
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                                {!topCustomers.length && (
                                    <EmptyState message="No issued invoice revenue in this period." />
                                )}
                                {filters.from && filters.to && (
                                    <Button asChild variant="outline" size="sm">
                                        <Link
                                            href={reports({
                                                query: {
                                                    type: 'top_customers',
                                                    from: filters.from,
                                                    to: filters.to,
                                                },
                                            })}
                                        >
                                            {t('Top 20 customers')}
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </details>
                    </div>
                    {auth.canManageSettings && backupStatus && (
                        <div
                            className={
                                'flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 ' +
                                (backupStatus.overdue
                                    ? 'border-amber-600/30 bg-amber-500/5'
                                    : '')
                            }
                        >
                            <div className="flex min-w-0 items-center gap-3">
                                <DatabaseBackup
                                    className={
                                        'size-4 shrink-0 ' +
                                        (backupStatus.overdue
                                            ? 'text-amber-600 dark:text-amber-400'
                                            : 'text-muted-foreground')
                                    }
                                    aria-hidden="true"
                                />
                                <div>
                                    <p className="text-sm font-medium">
                                        {t(
                                            backupStatus.overdue
                                                ? 'Backup recommended'
                                                : 'polish.Backup is current',
                                        )}
                                    </p>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {t('polish.Latest backup')}:{' '}
                                        {backupStatus.lastCreatedAt
                                            ? date(backupStatus.lastCreatedAt)
                                            : t('polish.No backup yet')}
                                    </p>
                                </div>
                            </div>
                            <Button asChild variant="ghost" size="sm">
                                <Link href={backups()}>
                                    {t('Backup and restore')}
                                </Link>
                            </Button>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
Dashboard.layout = { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] };
