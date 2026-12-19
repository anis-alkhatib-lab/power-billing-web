import { strict as assert } from 'node:assert';
import { test } from 'node:test';
import { dashboardQuery } from '../../resources/js/lib/dashboard-filters.ts';

void test('changing the dashboard week keeps the applied General date range', () => {
    assert.deepEqual(
        dashboardQuery('2026-11-01', { from: '2026-10-01', to: '2026-10-31' }),
        { week_start: '2026-11-01', from: '2026-10-01', to: '2026-10-31' },
    );
});
void test('changing or clearing General dates preserves the selected dashboard week', () => {
    assert.deepEqual(dashboardQuery('2026-10-25', { from: '', to: '' }), {
        week_start: '2026-10-25',
    });
    assert.deepEqual(dashboardQuery('2026-10-25', { to: '2026-10-31' }), {
        week_start: '2026-10-25',
        to: '2026-10-31',
    });
});
void test('dashboard navigation excludes unrelated report fields and keeps custom week starts', () => {
    assert.deepEqual(
        dashboardQuery('2026-12-30', {
            from: '2026-09-01',
            status: 'void',
            type: 'profit',
            customer_id: '7',
        }),
        { week_start: '2026-12-30', from: '2026-09-01' },
    );
});
