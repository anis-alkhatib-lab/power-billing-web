export const reportTypes = [
    'invoices',
    'invoices_by_customer',
    'invoices_by_customer_period',
    'invoices_by_period',
    'collections',
    'unpaid',
    'statement',
    'audit',
    'profit',
    'weekly_profit',
    'top_customers',
] as const;

export type ReportFilters = {
    type: string;
    customer_id: string;
    from: string;
    to: string;
    status: string;
    action: string;
    user_id: string;
};

export function reportNeedsCustomer(type: string): boolean {
    return [
        'statement',
        'invoices_by_customer',
        'invoices_by_customer_period',
    ].includes(type);
}

export function reportNeedsPeriod(type: string): boolean {
    return [
        'invoices_by_customer_period',
        'invoices_by_period',
        'profit',
        'weekly_profit',
        'top_customers',
    ].includes(type);
}

export function reportHasCustomer(type: string): boolean {
    return ![
        'invoices_by_period',
        'profit',
        'weekly_profit',
        'top_customers',
    ].includes(type);
}

export function reportHasStatus(type: string): boolean {
    return [
        'invoices',
        'invoices_by_customer',
        'invoices_by_customer_period',
        'invoices_by_period',
    ].includes(type);
}

export function initialReportFilters(
    filters: Record<string, string>,
): ReportFilters {
    return {
        type: filters.type || 'invoices',
        customer_id: String(filters.customer_id || 'all'),
        from: filters.from || '',
        to: filters.to || '',
        status: filters.status || 'all',
        action: filters.action || '',
        user_id: String(filters.user_id || 'all'),
    };
}

export function reportQuery(filters: ReportFilters): Record<string, string> {
    const query: Record<string, string> = { type: filters.type };
    const fields: (keyof ReportFilters)[] = [];
    if (reportHasCustomer(filters.type)) {
        fields.push('customer_id');
    }
    if (filters.type !== 'invoices_by_customer') {
        fields.push('from');
        if (filters.type !== 'weekly_profit') {
            fields.push('to');
        }
    }
    if (reportHasStatus(filters.type)) {
        fields.push('status');
    }
    if (filters.type === 'audit') {
        fields.push('action', 'user_id');
    }
    for (const field of fields) {
        const value = filters[field];
        if (value !== '' && value !== 'all') {
            query[field] = value;
        }
    }
    return query;
}

export function shiftReportWeek(start: string, days: number): string {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(start)) {
        return '';
    }
    const date = new Date(`${start}T00:00:00Z`);
    if (
        !Number.isFinite(date.getTime()) ||
        date.toISOString().slice(0, 10) !== start
    ) {
        return '';
    }
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
}
