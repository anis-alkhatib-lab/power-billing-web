import { strict as assert } from 'node:assert';
import { test } from 'node:test';
import {
    customerFilterQuery,
    invoiceFilterQuery,
} from '../../resources/js/lib/list-filters.ts';

const invoiceDefaults = {
    customer_id: 'all',
    billing_cycle: 'all',
    status: 'all',
    from: '',
    to: '',
};

void test('invoice date-only filtering never sends the All select placeholders', () => {
    assert.deepEqual(
        invoiceFilterQuery({
            ...invoiceDefaults,
            from: '2026-10-25',
            to: '2026-10-31',
        }),
        { from: '2026-10-25', to: '2026-10-31' },
    );
});

for (const [field, value] of Object.entries({
    customer_id: '42',
    billing_cycle: 'monthly',
    status: 'void',
})) {
    void test(`the invoice ${field} filter works independently`, () => {
        assert.deepEqual(
            invoiceFilterQuery({ ...invoiceDefaults, [field]: value }),
            { [field]: value },
        );
    });
}

void test('combined invoice filters retain every selection and omit stale pagination', () => {
    const filters = {
        customer_id: '42',
        billing_cycle: 'weekly',
        status: 'issued',
        from: '2026-10-25',
        to: '2026-10-31',
    };
    assert.deepEqual(invoiceFilterQuery({ ...filters, page: '3' }), filters);
    assert.deepEqual(invoiceFilterQuery(invoiceDefaults), {});
});

void test('customer search works with All status and preserves Arabic special characters and literal all', () => {
    for (const search of ['فادي & شارع + 1', 'all']) {
        assert.deepEqual(customerFilterQuery({ search, status: 'all' }), {
            search,
        });
    }
});

void test('customer status filtering works alone and together with search', () => {
    assert.deepEqual(customerFilterQuery({ search: '', status: 'inactive' }), {
        status: 'inactive',
    });
    assert.deepEqual(
        customerFilterQuery({ search: 'فادي', status: 'active' }),
        { search: 'فادي', status: 'active' },
    );
    assert.deepEqual(customerFilterQuery({ search: '', status: 'all' }), {});
});
