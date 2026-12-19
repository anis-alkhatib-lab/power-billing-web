<?php

use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StaffExpense;
use App\Models\Tariff;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('each report returns its own table and a complete summary for the selected filters', function (string $type, string $countLabel, int $rowCount, ?string $totalLabel, int $amount, string $column) {
    $this->travelTo(now()->setDate(2026, 9, 22)->startOfDay());
    $user = User::factory()->create(['locale' => 'en']);
    $customer = Customer::factory()->create();
    $tariff = Tariff::factory()->create();
    $issued = Invoice::factory()->for($customer)->recycle($tariff)->create(['status' => 'issued', 'number' => 'INV-LIVE', 'issued_at' => '2026-09-07 12:00:00', 'reading_on' => '2026-09-07', 'period_start' => '2026-09-01', 'period_end' => '2026-09-07', 'active_period' => '2026-09-01/2026-09-07', 'total_minor' => 100000]);
    Invoice::factory()->for($customer)->recycle($tariff)->create(['status' => 'void', 'number' => 'INV-CANCELLED', 'issued_at' => '2026-09-14 12:00:00', 'voided_at' => '2026-09-15 12:00:00', 'reading_on' => '2026-09-14', 'period_start' => '2026-09-08', 'period_end' => '2026-09-14', 'active_period' => null, 'total_minor' => 200000]);
    Invoice::factory()->for($customer)->recycle($tariff)->create(['status' => 'draft', 'reading_on' => '2026-09-21', 'period_start' => '2026-09-15', 'period_end' => '2026-09-21', 'active_period' => '2026-09-15/2026-09-21', 'total_minor' => 300000]);
    $payment = Payment::factory()->for($customer)->create(['number' => 'REC-LIVE', 'received_on' => '2026-09-20', 'amount_minor' => 10000, 'syp_minor' => 10000]);
    $issued->allocations()->create(['payment_id' => $payment->id, 'amount_minor' => 10000]);
    $reversed = Payment::factory()->for($customer)->create(['number' => 'REC-REVERSED', 'received_on' => '2026-09-21', 'amount_minor' => 2000, 'syp_minor' => 2000]);
    $reversed->reversal()->create(['user_id' => $user->id, 'reason' => 'Wrong receipt']);
    StaffExpense::factory()->for($user)->create(['amount_minor' => 3000, 'spent_on' => '2026-09-10', 'paid_at' => '2026-09-20 12:00:00', 'paid_by' => $user->id]);
    AuditEvent::record($user, 'invoice.issued', $issued);
    $filters = ['type' => $type, 'customer_id' => $customer->id, 'from' => '2026-09-01', 'to' => '2026-09-30'];

    $response = $this->actingAs($user)->get(route('reports.index', $filters))->assertOk();

    $response->assertInertia(fn (Assert $page) => $page->component('reports/index')->where('filters.type', $type)
        ->has('report.rows.data', $rowCount)->where('report.rows.total', $rowCount)->where('report.counts.'.$countLabel, $rowCount)
        ->has('report.columns.'.$column));
    if ($totalLabel !== null) {
        $response->assertInertia(fn (Assert $page) => $page->where('report.totals.'.$totalLabel, $amount));
    }
    $export = $this->get(route('reports.export', $filters))->assertOk()->streamedContent();
    expect($export)->toContain($countLabel, (string) $rowCount);
})->with([
    'invoice register' => ['invoices', 'Invoice count', 3, 'Invoice revenue', 100000, 'status'],
    'customer invoice history' => ['invoices_by_customer', 'Invoice count', 3, 'Outstanding invoice balance', 90000, 'period_start'],
    'customer billing period' => ['invoices_by_customer_period', 'Invoice count', 3, 'Invoice revenue', 100000, 'period_end'],
    'global billing period' => ['invoices_by_period', 'Invoice count', 3, 'Outstanding invoice balance', 90000, 'billing_cycle'],
    'collections' => ['collections', 'Receipts', 2, 'Payments received', 10000, 'exchange_rate'],
    'unpaid invoices' => ['unpaid', 'Invoice count', 1, 'Outstanding invoice balance', 90000, 'outstanding_minor'],
    'customer statement' => ['statement', 'Transactions', 6, 'Closing balance', 90000, 'balance_minor'],
    'audit trail' => ['audit', 'Audit events', 1, null, 0, 'actor'],
    'profit by month' => ['profit', 'Months', 1, 'Profit', 97000, 'overall_profit_minor'],
    'customer rankings' => ['top_customers', 'Customers in ranking', 1, 'Invoice revenue', 100000, 'rank'],
]);

test('every report returns an empty table and zero summary when no matching data exists', function (string $type, string $countLabel) {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();

    $response = $this->actingAs($user)->get(route('reports.index', ['type' => $type, 'customer_id' => $customer->id, 'from' => '2026-09-01', 'to' => '2026-09-30']))->assertOk();

    $response->assertInertia(fn (Assert $page) => $page->where('filters.type', $type)->has('report.rows.data', 0)->where('report.rows.total', 0)->where('report.counts.'.$countLabel, 0));
    foreach ($response->inertiaProps('report.totals') as $amount) {
        expect($amount)->toBe(0);
    }
})->with([
    ['invoices', 'Invoice count'], ['invoices_by_customer', 'Invoice count'], ['invoices_by_customer_period', 'Invoice count'],
    ['invoices_by_period', 'Invoice count'], ['collections', 'Receipts'], ['unpaid', 'Invoice count'],
    ['statement', 'Transactions'], ['audit', 'Audit events'], ['profit', 'Months'], ['top_customers', 'Customers in ranking'],
]);

test('All filters work without validation redirects and collection summaries separate reversals', function () {
    $user = User::factory()->create(['locale' => 'en']);
    Payment::factory()->create(['amount_minor' => 10000, 'syp_minor' => 10000]);
    $reversed = Payment::factory()->create(['amount_minor' => 2000, 'syp_minor' => 2000]);
    $reversed->reversal()->create(['user_id' => $user->id, 'reason' => 'Correction']);

    $this->actingAs($user)->get(route('reports.index', ['type' => 'collections', 'customer_id' => 'all', 'status' => 'all', 'user_id' => 'all']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.type', 'collections')->where('report.counts.Recorded receipts', 1)->where('report.counts.Reversed receipts', 1)
        ->where('report.totals.Gross receipts', 12000)->where('report.totals.Reversed receipt amounts', 2000)->where('report.totals.Payments received', 10000));
    $this->get(route('reports.export', ['type' => 'collections', 'customer_id' => 'all']))->assertOk();
});

test('report pagination keeps the selected report and filters with summaries covering every page', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    Payment::factory()->count(51)->for($customer)->create(['received_on' => '2026-09-20']);
    $filters = ['type' => 'collections', 'customer_id' => $customer->id, 'from' => '2026-09-01', 'to' => '2026-09-30'];

    $response = $this->actingAs($user)->get(route('reports.index', $filters))->assertOk();

    $response->assertInertia(fn (Assert $page) => $page->has('report.rows.data', 10)->where('report.counts.Receipts', 51)->where('report.totals.Payments received', 510000));
    $next = $response->inertiaProps('report.rows.next_page_url');
    expect($next)->toContain('type=collections', 'customer_id='.$customer->id, 'from=2026-09-01', 'to=2026-09-30');
    $this->get($next)->assertOk()->assertInertia(fn (Assert $page) => $page->where('filters.type', 'collections')
        ->where('filters.customer_id', (string) $customer->id)->has('report.rows.data', 10)->where('report.counts.Receipts', 51)->where('report.totals.Payments received', 510000));
});
