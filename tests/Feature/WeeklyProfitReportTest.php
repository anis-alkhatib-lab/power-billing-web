<?php

use App\Actions\IssueInvoice;
use App\Actions\Money;
use App\Actions\PayStaffExpenses;
use App\Actions\RecordPayment;
use App\Actions\SaveInvoice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StaffExpense;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('weekly profit matches every regular profit total across a month boundary including monthly bills and dated cash activity', function (string $locale) {
    $user = User::factory()->create(['locale' => $locale]);
    $tariff = Tariff::factory()->create();
    $first = Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'period_start' => '2026-09-21', 'period_end' => '2026-09-28', 'issued_at' => '2026-10-06 12:00:00', 'total_minor' => 75000]);
    $monthly = Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'billing_cycle' => 'monthly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'issued_at' => '2026-10-10 12:00:00', 'total_minor' => 125000]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'period_start' => '2026-10-04', 'period_end' => '2026-10-10', 'total_minor' => 35000]);
    $outside = Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'period_start' => '2026-09-21', 'period_end' => '2026-09-27', 'issued_at' => '2026-09-30 12:00:00', 'total_minor' => 40000]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'period_start' => '2026-10-05', 'period_end' => '2026-10-11', 'total_minor' => 50000]);
    foreach (['draft', 'void'] as $status) {
        Invoice::factory()->recycle($tariff)->create(['status' => $status, 'total_minor' => 900000]);
    }
    foreach ([[$first, '2026-09-28', 10000, false], [$monthly, '2026-10-04', 20000, false], [$monthly, '2026-10-05', 4000, false], [$first, '2026-09-30', 5000, true], [$outside, '2026-09-29', 15000, false]] as [$invoice, $received, $amount, $reverse]) {
        $payment = Payment::factory()->create(['customer_id' => $invoice->customer_id, 'received_on' => $received, 'amount_minor' => $amount, 'syp_minor' => $amount]);
        $invoice->allocations()->create(['payment_id' => $payment->id, 'amount_minor' => $amount]);
        if ($reverse) {
            $payment->reversal()->create(['user_id' => $user->id, 'reason' => 'Incorrect receipt']);
        }
    }
    Payment::factory()->create(['received_on' => '2026-09-30', 'syp_minor' => 30000]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-09-28', 'amount_minor' => 3000]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-04', 'amount_minor' => 2000, 'paid_at' => '2026-10-04 12:00:00', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-09-27', 'amount_minor' => 5000, 'paid_at' => '2026-09-28 12:00:00', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-05', 'amount_minor' => 7000]);
    $dates = ['from' => '2026-09-28', 'to' => '2026-10-04'];
    $expected = ['Invoice revenue' => 200000, 'Expenses incurred' => 5000, 'Profit' => 195000, 'Payments received' => 75000, 'Expenses reimbursed' => 7000, 'Net cash movement' => 68000];
    $this->actingAs($user);
    $regular = $this->get(route('reports.index', ['type' => 'profit', ...$dates]))->assertOk();
    expect($regular->inertiaProps('report.totals'))->toBe($expected);
    $weekly = $this->get(route('reports.index', ['type' => 'weekly_profit', 'from' => $dates['from'], 'to' => '2030-01-01', 'customer_id' => 999999, 'status' => 'void']))->assertOk();
    $weekly->assertInertia(fn (Assert $page) => $page
        ->where('filters.type', 'weekly_profit')->where('filters.from', $dates['from'])->where('filters.to', $dates['to'])
        ->missing('filters.customer_id')->missing('filters.status')
        ->where('report.totals', $expected)->has('report.rows.data', 1)->where('report.counts.Weeks', 1)
        ->where('report.rows.data.0.date', $dates['from'])->where('report.rows.data.0.period_end', $dates['to'])
        ->where('report.rows.data.0.issued_minor', 200000)->where('report.rows.data.0.net_cash_minor', 68000));
    $csv = $this->get(route('reports.export', ['type' => 'weekly_profit', 'from' => $dates['from']]))->assertOk()->streamedContent();
    expect($csv)->toContain($dates['from'], $dates['to'], '2000.00', '1950.00', '750.00', '70.00', '680.00');
    expect($csv)->toContain($locale === 'ar' ? 'إيرادات الفواتير' : 'Invoice revenue');
    $this->get(route('reports.index', ['type' => 'invoices_by_period', ...$dates]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.totals.Invoice revenue', 200000));
})->with(['en', 'ar']);

test('weekly profit defaults to Sunday through Saturday on billing day for every role', function (UserRole $role) {
    $this->travelTo(now()->setDate(2026, 10, 31)->setTime(12, 0));
    $this->actingAs(User::factory()->create(['role' => $role]))->get(route('reports.index', ['type' => 'weekly_profit']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentWeekStart', '2026-10-25')->where('filters.from', '2026-10-25')->where('filters.to', '2026-10-31')
            ->where('report.counts.Weeks', 1)->has('report.rows.data', 1)->where('report.rows.data.0.overall_profit_minor', 0));
})->with(UserRole::cases());

test('the current billing week rolls over on Sunday in the business timezone on screen and export', function (string $utcNow, string $from, string $to) {
    $this->travelTo(CarbonImmutable::parse($utcNow, 'UTC'));
    $this->actingAs(User::factory()->create(['locale' => 'en']))->get(route('reports.index', ['type' => 'weekly_profit']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('currentWeekStart', $from)->where('filters.from', $from)->where('filters.to', $to));
    expect($this->get(route('reports.export', ['type' => 'weekly_profit']))->assertOk()->streamedContent())->toContain($from, $to);
})->with([
    'before local Sunday' => ['2026-10-31 20:59:59', '2026-10-25', '2026-10-31'],
    'local Sunday while UTC is Saturday' => ['2026-10-31 21:00:00', '2026-11-01', '2026-11-07'],
    'year-crossing billing week' => ['2027-01-02 09:00:00', '2026-12-27', '2027-01-02'],
]);

test('Saturday meter readings billing collections and reimbursements stay together in separate billing weeks', function () {
    $user = User::factory()->create(['role' => UserRole::Accountant, 'locale' => 'en']);
    $customers = Customer::factory()->count(2)->create();
    Tariff::factory()->create();
    $this->actingAs($user);
    $expected = ['Invoice revenue' => 150000, 'Expenses incurred' => 5000, 'Profit' => 145000, 'Payments received' => 150000, 'Expenses reimbursed' => 5000, 'Net cash movement' => 145000];

    foreach ([['2026-10-25', '2026-10-31', '10'], ['2026-11-01', '2026-11-07', '20']] as [$from, $to, $reading]) {
        $this->travelTo(CarbonImmutable::parse($to.' 18:00:00', 'Asia/Damascus'));
        foreach ($customers as $customer) {
            $draft = app(SaveInvoice::class)->handle($user, ['customer_id' => $customer->id, 'billing_cycle' => 'weekly', 'period_start' => $from, 'period_end' => $to, 'reading_on' => $to, 'current_reading' => $reading]);
            $invoice = app(IssueInvoice::class)->handle($user, $draft);
            app(RecordPayment::class)->handle($user, ['customer_id' => $customer->id, 'currency' => 'SYP', 'amount' => Money::decimal($invoice->total_minor), 'exchange_rate' => null, 'received_on' => $to, 'notes' => null, 'request_key' => (string) Str::uuid()]);
        }
        StaffExpense::factory()->for($user)->create(['spent_on' => $from, 'amount_minor' => 3000]);
        StaffExpense::factory()->for($user)->create(['spent_on' => $to, 'amount_minor' => 2000]);
        app(PayStaffExpenses::class)->handle($user);

        $this->get(route('reports.index', ['type' => 'weekly_profit']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('currentWeekStart', $from)->where('filters.from', $from)->where('filters.to', $to)->where('report.totals', $expected));
        foreach (['profit', 'invoices_by_period'] as $type) {
            $this->get(route('reports.index', ['type' => $type, 'from' => $from, 'to' => $to]))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('report.totals.Invoice revenue', 150000));
        }
    }

    // The next Saturday's activity does not change the previous week's results.
    $this->get(route('reports.index', ['type' => 'weekly_profit', 'from' => '2026-10-25']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.to', '2026-10-31')->where('report.totals', $expected));
    $this->get(route('dashboard', ['from' => '2026-10-25', 'to' => '2026-11-07']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('chartPeriods.weekly', 2)
            ->where('chartPeriods.weekly.0.start_date', '2026-10-25')->where('chartPeriods.weekly.0.end_date', '2026-10-31')
            ->where('chartPeriods.weekly.1.start_date', '2026-11-01')->where('chartPeriods.weekly.1.end_date', '2026-11-07')
            ->where('chartPeriods.weekly.0.overall_profit_minor', 145000)->where('chartPeriods.weekly.1.overall_profit_minor', 145000)
            ->where('chartPeriods.weekly.0.net_cash_minor', 145000)->where('chartPeriods.weekly.1.net_cash_minor', 145000));
    $csv = $this->get(route('reports.export', ['type' => 'weekly_profit']))->assertOk()->streamedContent();
    expect($csv)->toContain('2026-11-01', '2026-11-07', '"Invoice revenue",1500.00', 'Profit,1450.00', '"Payments received",1500.00', '"Net cash movement",1450.00');
});

test('weekly profit accepts custom weeks across years on screen and export', function () {
    $this->actingAs(User::factory()->create())->get(route('reports.index', ['type' => 'weekly_profit', 'from' => '2026-12-30']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.to', '2027-01-05')->where('report.rows.data.0.period_end', '2027-01-05'));
    expect($this->get(route('reports.export', ['type' => 'weekly_profit', 'from' => '2026-12-30']))->assertOk()->streamedContent())->toContain('2026-12-30', '2027-01-05');
});

test('invalid weekly starts fail validation and guests cannot view or export the report', function () {
    $this->get(route('reports.index', ['type' => 'weekly_profit']))->assertRedirect(route('login'));
    $this->get(route('reports.export', ['type' => 'weekly_profit']))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create());
    foreach (['', '2026-02-30', 'invalid', ['2026-09-28']] as $from) {
        foreach (['reports.index', 'reports.export'] as $route) {
            $this->get(route($route, ['type' => 'weekly_profit', 'from' => $from]))->assertSessionHasErrors('from');
        }
    }
    $this->assertDatabaseCount('invoices', 0);
});
