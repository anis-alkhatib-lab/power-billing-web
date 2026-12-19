export type InvoiceListFilters = {
    customer_id: string;
    billing_cycle: string;
    status: string;
    from: string;
    to: string;
};

export type CustomerListFilters = {
    search: string;
    status: string;
};

export function invoiceFilterQuery(
    filters: InvoiceListFilters,
): Record<string, string> {
    const query: Record<string, string> = {};
    for (const field of [
        'customer_id',
        'billing_cycle',
        'status',
        'from',
        'to',
    ] as const) {
        const value = filters[field];
        if (value !== '' && value !== 'all') {
            query[field] = value;
        }
    }
    return query;
}

export function customerFilterQuery(
    filters: CustomerListFilters,
): Record<string, string> {
    const query: Record<string, string> = {};
    if (filters.search !== '') {
        query.search = filters.search;
    }
    if (filters.status !== '' && filters.status !== 'all') {
        query.status = filters.status;
    }
    return query;
}
