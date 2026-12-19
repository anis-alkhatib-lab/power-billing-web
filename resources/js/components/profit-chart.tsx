import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useFormat } from '@/hooks/use-format';
import { useTranslation } from '@/hooks/use-translation';

export type ChartView = 'daily' | 'weekly' | 'monthly';
export type ProfitPeriod = {
    date: string;
    start_date: string;
    end_date: string;
    overall_profit_minor: number;
    incurred_expenses_minor: number;
    received_minor: number;
    paid_expenses_minor: number;
};

export function ProfitChart({
    periods,
    view,
    cashFlow = false,
}: {
    periods: ProfitPeriod[];
    view: ChartView;
    cashFlow?: boolean;
}) {
    const { t, locale } = useTranslation();
    const { money, month, date } = useFormat();
    const [selectedDate, setSelectedDate] = useState<string | null>(null);
    const selected =
        periods.find((item) => item.date === selectedDate) ?? periods.at(-1);
    if (!selected) {
        return <EmptyState message="No profit activity in this period." />;
    }
    const series = cashFlow
        ? ([
              {
                  key: 'received_minor',
                  label: 'Payments received',
                  color: 'text-indigo-600 dark:text-indigo-400',
              },
              {
                  key: 'paid_expenses_minor',
                  label: 'Expenses reimbursed',
                  color: 'text-amber-600 dark:text-amber-400',
              },
          ] as const)
        : ([
              {
                  key: 'overall_profit_minor',
                  label: 'Profit',
                  color: 'text-teal-600 dark:text-teal-400',
              },
              {
                  key: 'incurred_expenses_minor',
                  label: 'Expenses incurred',
                  color: 'text-rose-600 dark:text-rose-400',
              },
          ] as const);
    const values = periods.flatMap((item) =>
        series.map((entry) => item[entry.key]),
    );
    const minimum = values.reduce(
        (lowest, value) => Math.min(lowest, value),
        0,
    );
    const maximum =
        values.reduce((highest, value) => Math.max(highest, value), 0) ||
        (minimum === 0 ? 100 : 0);
    const range = maximum - minimum;
    const width = 960;
    const x = (index: number) =>
        periods.length === 1 ? 520 : 100 + (index * 820) / (periods.length - 1);
    const y = (value: number) => 24 + ((maximum - value) / range) * 210;
    const label = (item: ProfitPeriod) =>
        view === 'monthly'
            ? month(item.date)
            : view === 'weekly'
              ? date(item.start_date) + ' – ' + date(item.end_date)
              : date(item.date);
    const compact = (value: number) =>
        new Intl.NumberFormat(locale, {
            notation: 'compact',
            maximumFractionDigits: 1,
        }).format(value / 100);
    const title = t(
        cashFlow ? 'Cash received and reimbursements' : 'Profit and expenses',
    );
    const labelStep = Math.max(1, Math.ceil(periods.length / 6));
    return (
        <div className="space-y-4">
            <div className="flex flex-wrap gap-5 text-sm">
                {series.map((item, index) => (
                    <span key={item.key} className="flex items-center gap-2">
                        <svg
                            aria-hidden="true"
                            className={'h-3 w-6 ' + item.color}
                            viewBox="0 0 24 10"
                        >
                            <line
                                x1="0"
                                x2="24"
                                y1="5"
                                y2="5"
                                stroke="currentColor"
                                strokeWidth="3"
                                strokeDasharray={
                                    index === 1 ? '6 4' : undefined
                                }
                            />
                        </svg>
                        {t(item.label)}
                    </span>
                ))}
            </div>
            <div
                className="overflow-x-auto rounded-lg border bg-muted/10"
                dir="ltr"
            >
                <svg
                    width="100%"
                    viewBox={'0 0 ' + width + ' 285'}
                    className="min-w-[640px]"
                    role="img"
                    aria-label={title}
                >
                    <title>{title}</title>
                    {[maximum, (maximum + minimum) / 2, minimum].map(
                        (value, index) => (
                            <g key={index} className="text-muted-foreground">
                                <line
                                    x1="95"
                                    x2="930"
                                    y1={y(value)}
                                    y2={y(value)}
                                    stroke="currentColor"
                                    strokeOpacity="0.15"
                                />
                                <text
                                    x="85"
                                    y={y(value) + 4}
                                    textAnchor="end"
                                    fill="currentColor"
                                    fontSize="12"
                                >
                                    {compact(value)}
                                </text>
                            </g>
                        ),
                    )}
                    <text
                        x="16"
                        y="17"
                        className="fill-muted-foreground"
                        fontSize="11"
                    >
                        SYP
                    </text>
                    <line
                        x1="95"
                        x2="930"
                        y1={y(0)}
                        y2={y(0)}
                        className="text-muted-foreground"
                        stroke="currentColor"
                        strokeOpacity="0.5"
                    />
                    {series.map((entry, index) => (
                        <polyline
                            key={entry.key}
                            points={periods
                                .map(
                                    (item, position) =>
                                        x(position) + ',' + y(item[entry.key]),
                                )
                                .join(' ')}
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="2.5"
                            strokeDasharray={index === 1 ? '6 4' : undefined}
                            className={entry.color}
                        />
                    ))}
                    {periods.map((item, index) => (
                        <g
                            key={item.date}
                            onMouseEnter={() => setSelectedDate(item.date)}
                            onClick={() => setSelectedDate(item.date)}
                        >
                            {series.map((entry) => (
                                <circle
                                    key={entry.key}
                                    cx={x(index)}
                                    cy={y(item[entry.key])}
                                    r={
                                        item.date === selected.date ||
                                        periods.length < 40
                                            ? 3.5
                                            : 1.5
                                    }
                                    fill="currentColor"
                                    className={entry.color}
                                >
                                    <title>
                                        {label(item) +
                                            ' · ' +
                                            t(entry.label) +
                                            ': ' +
                                            money(item[entry.key])}
                                    </title>
                                </circle>
                            ))}
                            <rect
                                x={
                                    x(index) -
                                    (periods.length === 1
                                        ? 20
                                        : 410 / (periods.length - 1))
                                }
                                y="20"
                                width={
                                    periods.length === 1
                                        ? 40
                                        : 820 / (periods.length - 1)
                                }
                                height="218"
                                fill="transparent"
                            >
                                <title>{label(item)}</title>
                            </rect>
                            {(index === 0 ||
                                index === periods.length - 1 ||
                                (index % labelStep === 0 &&
                                    index <
                                        periods.length -
                                            1 -
                                            labelStep / 2)) && (
                                <text
                                    x={x(index)}
                                    y="264"
                                    textAnchor={
                                        index === 0 && periods.length > 1
                                            ? 'start'
                                            : index === periods.length - 1 &&
                                                periods.length > 1
                                              ? 'end'
                                              : 'middle'
                                    }
                                    className="fill-muted-foreground"
                                    fontSize="12"
                                >
                                    {view === 'monthly'
                                        ? month(item.date)
                                        : date(item.start_date)}
                                </text>
                            )}
                        </g>
                    ))}
                </svg>
            </div>
            <label className="flex flex-wrap items-center gap-3 text-sm">
                {t('Choose a period')}
                <select
                    className="h-9 max-w-full rounded-md border bg-background px-3 text-foreground"
                    value={selected.date}
                    onChange={(event) => setSelectedDate(event.target.value)}
                >
                    {periods.map((item) => (
                        <option key={item.date} value={item.date}>
                            {label(item)}
                        </option>
                    ))}
                </select>
            </label>
            <div
                className="flex flex-wrap gap-x-6 gap-y-2 rounded-lg bg-muted/40 p-4 text-sm"
                aria-live="polite"
            >
                <strong>{label(selected)}</strong>
                {series.map((item) => (
                    <span key={item.key}>
                        {t(item.label)}:{' '}
                        <bdi className="font-semibold">
                            {money(selected[item.key])}
                        </bdi>
                    </span>
                ))}
            </div>
        </div>
    );
}
