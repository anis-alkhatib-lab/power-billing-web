<?php

use App\Actions\BuildReport;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StaffExpense;
use App\Models\Tariff;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Inertia\Testing\AssertableInertia as Assert;

test('profit details reconcile all six unchanged summaries and paginate the two tables independently', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $tariff = Tariff::factory()->create();
    Invoice::factory()->count(51)->recycle($tariff)->sequence(fn (Sequence $sequence) => ['number' => 'INV-DETAIL-'.$sequence->index])->create(['status' => 'issued', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'issued_at' => '2026-11-10 12:00:00', 'total_minor' => 10000]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'draft', 'period_end' => '2026-10-31', 'total_minor' => 999999]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'void', 'period_end' => '2026-10-31', 'total_minor' => 888888]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'period_end' => '2026-11-01', 'total_minor' => 777777]);
    Payment::factory()->count(51)->create(['received_on' => '2026-10-31', 'amount_minor' => 5000, 'syp_minor' => 5000]);
    Payment::factory()->create(['received_on' => '2026-10-25', 'currency' => 'USD', 'amount_minor' => 100, 'exchange_rate' => '120.000000', 'syp_minor' => 12000]);
    Payment::factory()->create(['received_on' => '2026-11-01', 'syp_minor' => 8000]);
    $reversed = Payment::factory()->create(['received_on' => '2026-10-31', 'syp_minor' => 9000]);
    $reversed->reversal()->create(['user_id' => $user->id, 'reason' => 'Wrong receipt']);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-25', 'amount_minor' => 3000, 'paid_at' => '2026-11-01 12:00:00', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-31', 'amount_minor' => 4000, 'paid_at' => '2026-10-31 23:59:59', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-24', 'amount_minor' => 2000, 'paid_at' => '2026-10-25 00:00:00', 'paid_by' => $user->id]);
    $expected = ['Invoice revenue' => 510000, 'Expenses incurred' => 7000, 'Profit' => 503000, 'Payments received' => 267000, 'Expenses reimbursed' => 6000, 'Net cash movement' => 261000];
    $filters = ['type' => 'weekly_profit', 'from' => '2026-10-25'];
    $this->actingAs($user);
    $first = $this->get(route('reports.index', $filters))->assertOk();
    $first->assertInertia(fn (Assert $page) => $page->where('report.totals', $expected)->where('report.counts.Weeks', 1)
        ->where('report.tables.profit.rows.total', 53)->has('report.tables.profit.rows.data', 10)
        ->where('report.tables.cash.rows.total', 54)->has('report.tables.cash.rows.data', 10)
        ->where('report.tables.profit.totals.issued_minor', 510000)->where('report.tables.profit.totals.incurred_expenses_minor', 7000)->where('report.tables.profit.totals.overall_profit_minor', 503000)
        ->where('report.tables.cash.totals.received_minor', 267000)->where('report.tables.cash.totals.paid_expenses_minor', 6000)->where('report.tables.cash.totals.net_cash_minor', 261000));
    $next = $first->inertiaProps('report.tables.profit.rows.next_page_url');
    expect($next)->toContain('profit_page=2', 'type=weekly_profit', 'from=2026-10-25');
    $this->get($next)->assertOk()->assertInertia(fn (Assert $page) => $page->where('report.totals', $expected)
        ->has('report.tables.profit.rows.data', 10)->where('report.tables.profit.rows.current_page', 2)
        ->where('report.tables.cash.rows.current_page', 1)->has('report.tables.cash.rows.data', 10)
        ->where('report.tables.profit.totals.issued_minor', 510000));
    $this->get(route('reports.index', [...$filters, 'cash_page' => 6, 'profit_page' => 6]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('report.tables.cash.rows.data', 4)->has('report.tables.profit.rows.data', 3)->where('report.totals', $expected));
    $this->get(route('reports.index', ['type' => 'profit', 'from' => '2026-10-25', 'to' => '2026-10-31']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.totals', $expected)->where('report.counts.Months', 1)->where('report.tables.cash.totals.net_cash_minor', 261000));
    $csv = $this->get(route('reports.export', [...$filters, 'profit_page' => 2, 'cash_page' => 2]))->assertOk()->streamedContent();
    expect($csv)->toContain('INV-DETAIL-0,', 'INV-DETAIL-50,', '2026-10-25', '2026-10-31', '"Totals (all pages)"', 'Profit = Sum(Invoice revenue) − Sum(Expenses incurred)', '"Payments received",2670.00');
});

test('every report keeps its summaries and provides record tables with correct full-data footers and translated formulas', function (string $type) {
    $user = User::factory()->create(['locale' => 'en']);
    $customer = Customer::factory()->create();
    $tariff = Tariff::factory()->create();
    $invoice = Invoice::factory()->for($customer)->recycle($tariff)->create(['status' => 'issued', 'number' => 'INV-SOURCE', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'issued_at' => '2026-10-31 12:00:00', 'total_minor' => 75000]);
    Invoice::factory()->for($customer)->recycle($tariff)->create(['status' => 'draft', 'period_start' => '2026-10-25', 'period_end' => '2026-10-31', 'active_period' => 'other', 'total_minor' => 90000]);
    $payment = Payment::factory()->for($customer)->create(['received_on' => '2026-10-31', 'syp_minor' => 10000]);
    $invoice->allocations()->create(['payment_id' => $payment->id, 'amount_minor' => 10000]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-31', 'amount_minor' => 2000, 'paid_at' => '2026-10-31 12:00:00', 'paid_by' => $user->id]);
    $filters = ['type' => $type, 'from' => '2026-10-25', 'to' => '2026-10-31'];
    if (in_array($type, ['statement', 'invoices_by_customer', 'invoices_by_customer_period'], true)) {
        $filters['customer_id'] = $customer->id;
    }
    $response = $this->actingAs($user)->get(route('reports.index', $filters))->assertOk();
    $applied = $response->inertiaProps('filters');
    $baseline = app(BuildReport::class)->handle($applied);
    $detailed = app(BuildReport::class)->handle($applied, true);
    foreach (['totals', 'counts', 'invoiceSummary', 'notes'] as $key) {
        expect($response->inertiaProps('report.'.$key))->toBe($baseline[$key]);
    }
    expect($detailed['tables'])->not->toBeEmpty();
    foreach ($detailed['tables'] as $table) {
        expect($table['formulas'])->not->toBeEmpty();
        foreach ($table['formulas'] as $formula) {
            expect(__('ui.'.$formula))->not->toBe('ui.'.$formula);
        }
        foreach ($table['totals'] as $key => $amount) {
            expect($amount)->toBe($key === 'balance_minor' ? $baseline['totals']['Closing balance'] : array_sum(array_column($table['rows'], $key)));
        }
    }
})->with(['invoices', 'invoices_by_customer', 'invoices_by_customer_period', 'invoices_by_period', 'collections', 'unpaid', 'statement', 'audit', 'profit', 'weekly_profit', 'top_customers']);

test('statement source rows expose the carried balance and footer is the closing balance rather than the sum of running balances', function () {
    $customer = Customer::factory()->create();
    Payment::factory()->for($customer)->create(['received_on' => '2026-09-01', 'syp_minor' => 5000]);
    Payment::factory()->for($customer)->create(['received_on' => '2026-10-01', 'syp_minor' => 2000]);
    Payment::factory()->for($customer)->create(['received_on' => '2026-10-02', 'syp_minor' => 3000]);
    $filters = ['type' => 'statement', 'customer_id' => $customer->id, 'from' => '2026-10-01', 'to' => '2026-10-31'];
    $report = app(BuildReport::class)->handle($filters, true);
    expect($report['counts']['Transactions'])->toBe(2);
    expect($report['tables']['records']['rows'])->toHaveCount(3);
    expect($report['tables']['records']['rows'][0])->toMatchArray(['is_opening' => true, 'balance_minor' => -5000, 'debit_minor' => 0, 'credit_minor' => 0]);
    expect($report['tables']['records']['totals'])->toBe(['debit_minor' => 0, 'credit_minor' => 5000, 'balance_minor' => -10000]);
    $empty = app(BuildReport::class)->handle([...$filters, 'from' => '2026-11-01', 'to' => '2026-11-30'], true);
    expect($empty['tables']['records']['rows'])->toHaveCount(1);
    expect($empty['tables']['records']['totals']['balance_minor'])->toBe(-10000);
});

test('rankings show the individual invoices of only the existing top twenty customers', function () {
    $tariff = Tariff::factory()->create();
    for ($index = 1; $index <= 21; $index++) {
        $customer = Customer::factory()->create();
        Invoice::factory()->for($customer)->recycle($tariff)->create(['status' => 'issued', 'period_end' => '2026-10-31', 'total_minor' => $index * 10000, 'number' => 'INV-RANK-'.$index]);
        if ($index === 21) {
            Invoice::factory()->for($customer)->recycle($tariff)->create(['status' => 'issued', 'active_period' => 'other', 'period_end' => '2026-10-31', 'total_minor' => 10000, 'number' => 'INV-RANK-EXTRA']);
        }
    }
    $report = app(BuildReport::class)->handle(['type' => 'top_customers', 'from' => '2026-10-01', 'to' => '2026-10-31'], true);
    $table = $report['tables']['records'];
    expect($report['counts'])->toBe(['Customers in ranking' => 20, 'Issued invoice count' => 21]);
    expect($table['rows'])->toHaveCount(21);
    expect(array_column($table['rows'], 'number'))->toContain('INV-RANK-EXTRA')->not->toContain('INV-RANK-1');
    expect($table['totals']['issued_minor'])->toBe($report['totals']['Invoice revenue']);
});

test('Arabic CSV exports include records totals and readable localized formulas and never export only the selected page', function () {
    $user = User::factory()->create(['locale' => 'ar']);
    $tariff = Tariff::factory()->create();
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'number' => 'INV-AR-SOURCE', 'period_end' => '2026-10-31', 'total_minor' => 75000]);
    $csv = $this->actingAs($user)->get(route('reports.export', ['type' => 'weekly_profit', 'from' => '2026-10-25', 'profit_page' => 9]))->assertOk()->streamedContent();
    expect($csv)->toContain('INV-AR-SOURCE', 'الإجماليات (جميع الصفحات)', 'الربح = مجموع(إيرادات الفواتير) − مجموع(المصروفات المتكبدة)')->not->toContain('formula.');
    $this->get(route('reports.index', ['type' => 'weekly_profit', 'profit_page' => 0, 'cash_page' => 'bad']))->assertSessionHasErrors(['profit_page', 'cash_page']);
});

test('empty weeks keep zero detail footers and negative profits and unsafe source text export correctly', function () {
    $user = User::factory()->create(['locale' => 'en', 'name' => '@Staff']);
    $filters = ['type' => 'weekly_profit', 'from' => '2026-10-25'];
    $this->actingAs($user)->get(route('reports.index', $filters))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.counts.Weeks', 1)->where('report.tables.profit.rows.total', 0)->where('report.tables.cash.rows.total', 0)->where('report.tables.profit.totals.overall_profit_minor', 0)->where('report.tables.cash.totals.net_cash_minor', 0));
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-31', 'amount_minor' => 1500, 'reason' => '=UNSAFE()', 'paid_at' => '2026-10-31 12:00:00', 'paid_by' => $user->id]);
    $customer = Customer::factory()->create(['name' => '+Customer']);
    Payment::factory()->for($customer)->create(['received_on' => '2026-10-31', 'syp_minor' => 2000]);
    $this->get(route('reports.index', $filters))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.tables.profit.totals.overall_profit_minor', -1500)->where('report.tables.cash.totals.net_cash_minor', 500));
    $csv = $this->get(route('reports.export', $filters))->assertOk()->streamedContent();
    expect($csv)->toContain("'=UNSAFE()", "'@Staff", "'+Customer", ',-15.00')->not->toContain("'-15.00");
});
