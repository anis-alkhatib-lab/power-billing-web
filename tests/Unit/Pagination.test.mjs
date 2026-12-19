import { strict as assert } from 'node:assert';
import { test } from 'node:test';
import {
    paginationItems,
    paginationUrl,
} from '../../resources/js/lib/pagination.ts';

void test('numbered pagination shows all short ranges including empty and single-page results', () => {
    assert.deepEqual(paginationItems(1, 0), [1]);
    assert.deepEqual(paginationItems(1, 1), [1]);
    assert.deepEqual(paginationItems(3, 7), [1, 2, 3, 4, 5, 6, 7]);
});

void test('long pagination ranges have bounded first middle and last windows with ellipses', () => {
    assert.deepEqual(paginationItems(1, 20), [
        1,
        2,
        3,
        4,
        5,
        'end-ellipsis',
        20,
    ]);
    assert.deepEqual(paginationItems(10, 20), [
        1,
        'start-ellipsis',
        9,
        10,
        11,
        'end-ellipsis',
        20,
    ]);
    assert.deepEqual(paginationItems(20, 20), [
        1,
        'start-ellipsis',
        16,
        17,
        18,
        19,
        20,
    ]);
    assert.deepEqual(paginationItems(4, 8), [1, 2, 3, 4, 5, 'end-ellipsis', 8]);
    assert.deepEqual(paginationItems(5, 8), [
        1,
        'start-ellipsis',
        4,
        5,
        6,
        7,
        8,
    ]);
});

void test('mobile pagination keeps three nearby numbers and gap indicators without a large page list', () => {
    assert.deepEqual(paginationItems(1, 20, true), [1, 2, 3, 'end-ellipsis']);
    assert.deepEqual(paginationItems(10, 20, true), [
        'start-ellipsis',
        9,
        10,
        11,
        'end-ellipsis',
    ]);
    assert.deepEqual(paginationItems(20, 20, true), [
        'start-ellipsis',
        18,
        19,
        20,
    ]);
    assert.deepEqual(paginationItems(1, 3, true), [1, 2, 3]);
});

void test('every valid page remains reachable and ranges stay ordered unique bounded and centered on the active page', () => {
    for (const compact of [false, true]) {
        for (const last of [1, 2, 3, 7, 8, 9, 20, 1000]) {
            for (let current = 1; current <= last; current++) {
                const items = paginationItems(current, last, compact);
                const numbers = items.filter(
                    (item) => typeof item === 'number',
                );
                assert.ok(numbers.includes(current));
                assert.ok(
                    numbers.every((value) => value >= 1 && value <= last),
                );
                assert.deepEqual(
                    numbers,
                    [...new Set(numbers)].sort((a, b) => a - b),
                );
                assert.ok(items.length <= (compact ? 5 : 7));
            }
        }
    }
});

void test('number links preserve applied filters unicode anchors and the server origin', () => {
    const source =
        'http://127.0.0.1:8100/customers?search=%D9%81%D8%A7%D8%AF%D9%8A%20%26%20A%2BB&status=inactive&page=1#results';
    const url = new URL(paginationUrl(source, 'page', 4));
    assert.equal(url.origin, 'http://127.0.0.1:8100');
    assert.equal(url.searchParams.get('search'), 'فادي & A+B');
    assert.equal(url.searchParams.get('status'), 'inactive');
    assert.equal(url.searchParams.get('page'), '4');
    assert.equal(url.hash, '#results');
});

void test('number and boundary links change only the correct table page parameter', () => {
    for (const target of [1, 3, 6]) {
        const url = new URL(
            paginationUrl(
                'https://billing.test/reports?type=weekly_profit&from=2026-10-25&profit_page=1&cash_page=4',
                'profit_page',
                target,
            ),
        );
        assert.equal(url.searchParams.get('profit_page'), String(target));
        assert.equal(url.searchParams.get('cash_page'), '4');
        assert.equal(url.searchParams.get('from'), '2026-10-25');
    }
    assert.equal(
        paginationUrl(
            '/customers/42?invoices_page=1&page=3',
            'invoices_page',
            2,
        ),
        '/customers/42?invoices_page=2&page=3',
    );
});
