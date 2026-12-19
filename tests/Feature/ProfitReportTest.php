<?php

use App\Actions\BuildProfitReport;
use App\Actions\BuildReport;
use App\Actions\Money;
use App\Actions\RecordPayment;
use App\Actions\ReversePayment;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\StaffExpense;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('profit revenue matches invoice revenue by billing-period end date regardless of issue date on screen export and charts', function (string $from, string $to, int $expected) {
    $user = User::factory()->create(['locale' => 'en']);
    $tariff = Tariff::factory()->create();
    foreach ([
        ['issued', '2026-08-30', '2026-09-05', '2026-10-01', 75000],
        ['issued', '2026-09-12', '2026-09-19', '2026-10-02', 125000],
        ['issued', '2026-08-20', '2026-10-05', '2026-10-06', 35000],
        ['issued', '2026-08-01', '2026-09-04', '2026-09-06', 40000],
        ['issued', '2026-09-13', '2026-09-20', '2026-09-07', 50000],
        ['void', '2026-09-06', '2026-09-08', '2026-09-09', 10000],
        ['draft', '2026-09-06', '2026-09-08', null, 20000],
    ] as [$status, $start, $end, $issued, $amount]) {
        Invoice::factory()->recycle($tariff)->create([
            'status' => $status, 'period_start' => $start, 'period_end' => $end,
            'issued_at' => $issued, 'total_minor' => $amount,
        ]);
    }
    StaffExpense::factory()->for($user)->create(['spent_on' => $from, 'amount_minor' => 1000]);
    $dates = ['from' => $from, 'to' => $to];
    $this->actingAs($user);

    $this->get(route('reports.index', ['type' => 'invoices_by_period', ...$dates]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.totals.Invoice revenue', $expected));
    $this->get(route('reports.index', ['type' => 'profit', ...$dates]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.totals.Invoice revenue', $expected)
            ->where('report.totals.Profit', $expected - 1000));
    $this->get(route('reports.index', ['type' => 'top_customers', ...$dates]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.totals.Invoice revenue', $expected));
    $this->get(route('dashboard', $dates))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('stats.overallProfitMinor', $expected - 1000));

    $amount = Money::decimal($expected);
    expect($this->get(route('reports.export', ['type' => 'invoices_by_period', ...$dates]))->assertOk()->streamedContent())
        ->toContain('"Invoice revenue",'.$amount);
    expect($this->get(route('reports.export', ['type' => 'profit', ...$dates]))->assertOk()->streamedContent())
        ->toContain('"Invoice revenue",'.$amount);

    $profit = app(BuildProfitReport::class)->handle($dates, true);
    expect(array_sum(array_column($profit['rows'], 'issued_minor')))->toBe($expected);
    foreach (['daily', 'weekly', 'monthly'] as $view) {
        expect(array_sum(array_column($profit['chartPeriods'][$view], 'issued_minor')))->toBe($expected);
    }
})->with([
    'range includes only invoice ends' => ['2026-09-05', '2026-09-12', 75000],
    'single day at invoice end' => ['2026-09-05', '2026-09-05', 75000],
    'single day at invoice start' => ['2026-09-12', '2026-09-12', 0],
    'range inside a spanning invoice' => ['2026-09-06', '2026-09-11', 0],
    'multiple months count each invoice once' => ['2026-09-01', '2026-10-10', 325000],
]);

test('profit reports and dashboard reconcile billing periods receipts incurred costs and reimbursements', function () {
    $this->travelTo(now()->setDate(2026, 11, 5)->startOfDay());
    $user = User::factory()->create(['role' => UserRole::Owner, 'locale' => 'en']);
    $tariff = Tariff::factory()->create();
    $first = Customer::factory()->create(['created_at' => '2026-10-01 00:00:00']);
    $second = Customer::factory()->create(['created_at' => '2026-10-31 23:59:59']);
    $old = Customer::factory()->create(['created_at' => '2026-09-30 23:59:59']);
    $future = Customer::factory()->create(['created_at' => '2026-11-01 00:00:00']);
    Invoice::factory()->recycle($tariff)->for($first)->create(['status' => 'issued', 'issued_at' => '2026-10-01 00:00:00', 'period_start' => '2026-10-01', 'period_end' => '2026-10-01', 'total_minor' => 10000]);
    Invoice::factory()->recycle($tariff)->for($second)->create(['status' => 'issued', 'issued_at' => '2026-10-31 23:59:59', 'period_start' => '2026-10-31', 'period_end' => '2026-10-31', 'total_minor' => 5000]);
    Invoice::factory()->recycle($tariff)->for($old)->create(['status' => 'issued', 'issued_at' => '2026-09-30 23:59:59', 'period_start' => '2026-09-30', 'period_end' => '2026-09-30', 'total_minor' => 4000]);
    Invoice::factory()->recycle($tariff)->for($future)->create(['status' => 'issued', 'issued_at' => '2026-11-01 00:00:00', 'period_start' => '2026-11-01', 'period_end' => '2026-11-01', 'total_minor' => 6000]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'void', 'issued_at' => '2026-10-15 12:00:00', 'period_start' => '2026-10-15', 'period_end' => '2026-10-15', 'total_minor' => 70000]);
    Invoice::factory()->recycle($tariff)->create(['total_minor' => 80000]);
    $pay = fn (Customer $customer, string $amount, string $date) => app(RecordPayment::class)->handle($user, ['customer_id' => $customer->id, 'amount' => $amount, 'currency' => 'SYP', 'exchange_rate' => null, 'received_on' => $date, 'notes' => null, 'request_key' => (string) Str::uuid()]);
    $pay($first, '30', '2026-10-01');
    $pay($first, '90', '2026-10-31');
    $pay($second, '20', '2026-10-15');
    $pay($old, '50', '2026-10-15');
    $reversed = $pay($second, '10', '2026-10-20');
    app(ReversePayment::class)->handle($user, $reversed, 'Incorrect receipt');
    $pay($second, '30', '2026-11-01');
    $pay($future, '5', '2026-11-01');
    StaffExpense::factory()->for($user)->create(['amount_minor' => 1000, 'spent_on' => '2026-10-01']);
    StaffExpense::factory()->for($user)->create(['amount_minor' => 2000, 'spent_on' => '2026-10-31', 'paid_at' => '2026-10-31 23:59:59', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['amount_minor' => 3000, 'spent_on' => '2026-09-30', 'paid_at' => '2026-10-01 00:00:00', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['amount_minor' => 4000, 'spent_on' => '2026-11-01', 'paid_at' => '2026-11-01 00:00:00', 'paid_by' => $user->id]);
    $filters = ['type' => 'profit', 'from' => '2026-10-01', 'to' => '2026-10-31', 'customer_id' => 999999];

    $response = $this->actingAs($user)->get(route('reports.index', $filters));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('reports/index')
        ->where('report.totals.Invoice revenue', 15000)->where('report.totals.Expenses incurred', 3000)->where('report.totals.Profit', 12000)
        ->where('report.totals.Payments received', 19000)->where('report.totals.Expenses reimbursed', 5000)->where('report.totals.Net cash movement', 14000)
        ->has('report.rows.data', 1)->where('report.rows.data.0.date', '2026-10-01')->missing('filters.customer_id'));
    $this->get(route('dashboard', ['from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')
        ->where('stats.overallProfitMinor', 12000)->where('stats.netCashMinor', 14000)->where('stats.paidExpensesMinor', 5000)->where('stats.newCustomers', 2)
        ->where('chartPeriods.monthly.0.overall_profit_minor', 12000)->where('chartPeriods.monthly.0.net_cash_minor', 14000)
        ->has('topCustomers', 2)->where('topCustomers.0.customer_id', $first->id)->where('topCustomers.0.revenue_minor', 10000));
    $export = $this->get(route('reports.export', $filters))->assertOk();
    expect($export->streamedContent())->toContain('Net cash movement', '150.00', '30.00', '120.00', '190.00', '50.00', '140.00')->not->toContain('Real profit');
    $user->forceFill(['locale' => 'ar'])->save();
    $arabicExport = $this->actingAs($user->fresh())->get(route('reports.export', $filters))->assertOk();
    expect($arabicExport->streamedContent())->toContain('صافي الحركة النقدية')->not->toContain('الربح الفعلي');
});

test('profit retains losses and returns zero totals for an empty period', function () {
    StaffExpense::factory()->create(['amount_minor' => 15000, 'spent_on' => '2026-10-10', 'paid_at' => '2026-11-01 12:00:00']);
    StaffExpense::factory()->create(['amount_minor' => 12000, 'spent_on' => '2026-09-30', 'paid_at' => '2026-10-10 12:00:00']);

    $profit = app(BuildReport::class)->handle(['type' => 'profit', 'from' => '2026-10-01', 'to' => '2026-10-31']);
    $empty = app(BuildReport::class)->handle(['type' => 'profit', 'from' => '2026-12-01', 'to' => '2026-12-31']);

    expect($profit['totals']['Profit'])->toBe(-15000);
    expect($profit['totals']['Net cash movement'])->toBe(-12000);
    expect($empty['rows'])->toBe([]);
    expect($empty['totals'])->toBe(['Invoice revenue' => 0, 'Expenses incurred' => 0, 'Profit' => 0, 'Payments received' => 0, 'Expenses reimbursed' => 0, 'Net cash movement' => 0]);
});

test('monthly profit separates invoice billing periods from later cash settlement', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    Invoice::factory()->for($customer)->create(['status' => 'issued', 'issued_at' => '2026-09-30 23:59:59', 'period_start' => '2026-09-30', 'period_end' => '2026-09-30']);
    app(RecordPayment::class)->handle($user, ['customer_id' => $customer->id, 'amount' => '50', 'currency' => 'SYP', 'exchange_rate' => null, 'received_on' => '2026-10-01', 'notes' => null, 'request_key' => (string) Str::uuid()]);
    StaffExpense::factory()->for($user)->create(['amount_minor' => 2000, 'spent_on' => '2026-09-30', 'paid_at' => '2026-10-01 12:00:00', 'paid_by' => $user->id]);

    $response = $this->actingAs($user)->get(route('dashboard', ['from' => '2026-09-01', 'to' => '2026-10-31']));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')->has('chartPeriods.monthly', 2)
        ->where('chartPeriods.monthly.0.date', '2026-09-01')->where('chartPeriods.monthly.0.overall_profit_minor', 73000)->where('chartPeriods.monthly.0.net_cash_minor', 0)
        ->where('chartPeriods.monthly.1.date', '2026-10-01')->where('chartPeriods.monthly.1.overall_profit_minor', 0)->where('chartPeriods.monthly.1.net_cash_minor', 3000)
        ->where('stats.overallProfitMinor', 73000)->where('stats.netCashMinor', 3000));
});

test('rankings show the top twenty and dashboard top ten with stable ties and date boundaries', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $tariff = Tariff::factory()->create();
    $customers = [];
    for ($index = 1; $index <= 23; $index++) {
        $customer = Customer::factory()->create(['name' => 'Customer '.$index, 'status' => $index === 22 ? 'inactive' : 'active']);
        $customers[$index] = $customer;
        Invoice::factory()->recycle($tariff)->for($customer)->create(['status' => 'issued', 'issued_at' => '2026-10-31 23:59:59', 'period_start' => '2026-10-31', 'period_end' => '2026-10-31', 'total_minor' => $index >= 22 ? 2300 : $index * 100]);
    }
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'issued_at' => '2026-11-01 00:00:00', 'period_start' => '2026-11-01', 'period_end' => '2026-11-01', 'total_minor' => 999999]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'void', 'issued_at' => '2026-10-15 12:00:00', 'period_start' => '2026-10-15', 'period_end' => '2026-10-15', 'total_minor' => 999999]);
    Invoice::factory()->recycle($tariff)->create(['total_minor' => 999999]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'issued_at' => '2026-10-15 12:00:00', 'period_start' => '2026-10-15', 'period_end' => '2026-10-15', 'total_minor' => 0]);
    $filters = ['from' => '2026-10-01', 'to' => '2026-10-31'];

    $this->actingAs($user)->get(route('reports.index', ['type' => 'top_customers', ...$filters]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('reports/index')
        ->has('report.rows.data', 10)->where('report.rows.data.0.customer_id', $customers[22]->id)->where('report.rows.data.1.customer_id', $customers[23]->id)
        ->where('report.rows.total', 20)->where('report.rows.data.9.customer_id', $customers[14]->id)->where('report.rows.data.9.rank', 10));
    $this->get(route('reports.index', ['type' => 'top_customers', ...$filters, 'page' => 2]))->assertOk()->assertInertia(fn (Assert $page) => $page->has('report.rows.data', 10)->where('report.rows.data.9.customer_id', $customers[4]->id)->where('report.rows.data.9.rank', 20));
    $this->get(route('dashboard', $filters))->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')
        ->has('topCustomers', 10)->where('topCustomers.0.customer_id', $customers[22]->id)->where('topCustomers.9.customer_id', $customers[14]->id));
    $export = $this->get(route('reports.export', ['type' => 'top_customers', ...$filters]))->assertOk();
    expect($export->streamedContent())->toContain('Customer 22', 'Customer 23', 'Customer 4')->not->toContain('Customer 3,');
});

test('profit and customer performance reports require an inclusive valid date range', function (string $type) {
    $this->actingAs(User::factory()->create())->get(route('reports.index', ['type' => $type]))->assertSessionHasErrors(['from', 'to']);
    $this->get(route('reports.export', ['type' => $type, 'from' => '2026-10-01']))->assertSessionHasErrors('to');
    $this->get(route('reports.index', ['type' => $type, 'from' => '2026-10-31', 'to' => '2026-10-01']))->assertSessionHasErrors('to');
    $this->get(route('reports.index', ['type' => $type, 'from' => '2026-10-01', 'to' => '2026-10-01']))->assertOk();
})->with(['profit', 'top_customers']);
