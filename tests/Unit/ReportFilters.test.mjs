import { strict as assert } from 'node:assert';
import { test } from 'node:test';
import {
    initialReportFilters,
    reportQuery,
    shiftReportWeek,
} from '../../resources/js/lib/report-filters.ts';

const selected = {
    customer_id: '42',
    from: '2026-09-01',
    to: '2026-09-30',
    status: 'issued',
    action: 'invoice.issued',
    user_id: '7',
};

for (const [type, fields] of Object.entries({
    invoices: ['customer_id', 'from', 'to', 'status'],
    invoices_by_customer: ['customer_id', 'status'],
    invoices_by_customer_period: ['customer_id', 'from', 'to', 'status'],
    invoices_by_period: ['from', 'to', 'status'],
    collections: ['customer_id', 'from', 'to'],
    unpaid: ['customer_id', 'from', 'to'],
    statement: ['customer_id', 'from', 'to'],
    audit: ['customer_id', 'from', 'to', 'action', 'user_id'],
    profit: ['from', 'to'],
    weekly_profit: ['from'],
    top_customers: ['from', 'to'],
})) {
    void test(`${type} submits the selected report with only its applicable filters`, () => {
        const data = { type, ...selected, page: '9' };
        const expected = {
            type,
            ...Object.fromEntries(
                fields.map((field) => [field, selected[field]]),
            ),
        };

        assert.deepEqual(reportQuery(data), expected);
        assert.equal(data.type, type);
        assert.equal(data.customer_id, '42');
    });
}

void test('All filters are omitted before building the GET request without resetting the report', () => {
    const data = initialReportFilters({ type: 'collections' });

    assert.deepEqual(reportQuery(data), { type: 'collections' });
    assert.equal(data.type, 'collections');
    assert.equal(data.customer_id, 'all');
    assert.equal(data.user_id, 'all');
});

void test('week navigation and derived end dates cross months leap days and years in UTC', () => {
    assert.equal(shiftReportWeek('2026-10-25', 6), '2026-10-31');
    assert.equal(shiftReportWeek('2026-10-25', 7), '2026-11-01');
    assert.equal(shiftReportWeek('2026-11-01', -7), '2026-10-25');
    assert.equal(shiftReportWeek('2026-09-28', 6), '2026-10-04');
    assert.equal(shiftReportWeek('2026-09-28', -7), '2026-09-21');
    assert.equal(shiftReportWeek('2026-12-28', 7), '2027-01-04');
    assert.equal(shiftReportWeek('2024-02-26', 6), '2024-03-03');
    assert.equal(shiftReportWeek('', 6), '');
    assert.equal(shiftReportWeek('2026-02-30', 6), '');
    assert.equal(shiftReportWeek('not a date', 7), '');
});

void test('URL filters restore the same report and selections for pagination and history', () => {
    const filters = {
        type: 'invoices_by_customer_period',
        customer_id: '42',
        from: '2026-09-01',
        to: '2026-09-30',
        status: 'void',
    };

    assert.deepEqual(reportQuery(initialReportFilters(filters)), filters);
});

void test('incomplete required filters keep the selected report so validation can identify missing fields', () => {
    assert.deepEqual(reportQuery(initialReportFilters({ type: 'statement' })), {
        type: 'statement',
    });
    assert.deepEqual(
        reportQuery(
            initialReportFilters({ type: 'profit', from: '2026-09-01' }),
        ),
        { type: 'profit', from: '2026-09-01' },
    );
});
