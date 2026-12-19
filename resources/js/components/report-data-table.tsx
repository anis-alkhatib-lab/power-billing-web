import { EmptyState } from '@/components/empty-state';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { useFormat } from '@/hooks/use-format';
import { useTranslation } from '@/hooks/use-translation';
import type { ReportRow, ReportTable } from '@/types/report';

export function ReportDataTable({
    table,
    showTitle = true,
}: {
    table: ReportTable;
    showTitle?: boolean;
}) {
    const { t } = useTranslation();
    const { money, number, date } = useFormat();
    const columns = Object.entries(table.columns);
    function cell(key: string, row: ReportRow) {
        const value = row[key];
        if (key === 'status' && row.invoice_status) {
            return <StatusBadge status={String(row.invoice_status)} />;
        }
        if (value === null || value === undefined || value === '') {
            return '—';
        }
        if (key.endsWith('_minor')) {
            return money(Number(value));
        }
        if (['rank', 'invoice_count'].includes(key)) {
            return number(Number(value));
        }
        if (['date', 'period_start', 'period_end'].includes(key)) {
            const text = String(value);
            return `${date(text.slice(0, 10))}${text.length > 10 ? ` · ${text.slice(11)}` : ''}`;
        }
        return String(value);
    }

    return (
        <section className="space-y-3" aria-label={t(table.title)}>
            {showTitle && (
                <h2 className="text-lg font-semibold">{t(table.title)}</h2>
            )}
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full text-sm tabular-nums">
                    <caption className="sr-only">{t(table.title)}</caption>
                    <thead className="bg-muted">
                        <tr>
                            {columns.map(([key, label]) => (
                                <th
                                    key={key}
                                    scope="col"
                                    className={`p-3 whitespace-nowrap ${key.endsWith('_minor') ? 'text-end' : 'text-start'}`}
                                >
                                    {t(label)}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {!table.rows.data.length && (
                            <tr>
                                <td colSpan={columns.length}>
                                    <EmptyState message="No data found." />
                                </td>
                            </tr>
                        )}
                        {table.rows.data.map((row, index) => (
                            <tr
                                key={index}
                                className={`border-t ${row.is_opening ? 'bg-muted/30 font-medium' : ''}`}
                            >
                                {columns.map(([key]) => (
                                    <td
                                        key={key}
                                        className={`max-w-sm p-3 ${key.endsWith('_minor') ? 'text-end whitespace-nowrap' : ['date', 'number', 'code', 'period_start', 'period_end'].includes(key) ? 'whitespace-nowrap' : 'break-words'}`}
                                    >
                                        <bdi>{cell(key, row)}</bdi>
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                    <tfoot className="border-t-2 bg-muted/50 font-semibold">
                        <tr>
                            {columns.map(([key], index) =>
                                index === 0 ? (
                                    <th
                                        key={key}
                                        scope="row"
                                        className="min-w-44 p-3 text-start"
                                    >
                                        {t('Totals (all pages)')}
                                        <span className="mt-1 block text-xs font-normal text-muted-foreground">
                                            {t('Rows')}:{' '}
                                            <bdi>
                                                {number(table.rows.total)}
                                            </bdi>
                                        </span>
                                    </th>
                                ) : (
                                    <td
                                        key={key}
                                        className={`p-3 ${key.endsWith('_minor') ? 'text-end whitespace-nowrap' : 'text-start'}`}
                                    >
                                        <bdi>
                                            {table.totals[key] !== undefined
                                                ? money(table.totals[key])
                                                : '—'}
                                        </bdi>
                                    </td>
                                ),
                            )}
                        </tr>
                    </tfoot>
                </table>
            </div>
            <ul
                className="list-inside list-disc space-y-1 text-sm text-muted-foreground"
                aria-label={t('Summary calculations')}
            >
                {Object.entries(table.formulas).map(([label, formula]) => (
                    <li key={label}>
                        <span className="font-medium text-foreground">
                            {t(label)} ={' '}
                        </span>
                        {t(formula)}
                    </li>
                ))}
            </ul>
            <Pagination page={table.rows} pageName={table.page_name} />
        </section>
    );
}
