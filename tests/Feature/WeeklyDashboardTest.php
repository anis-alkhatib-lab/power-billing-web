<?php

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StaffExpense;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

test('weekly dashboard agrees with the weekly report while week and General date ranges stay independent', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-02 12:00:00', 'Asia/Damascus'));
    $user = User::factory()->create(['role' => UserRole::Accountant, 'locale' => 'en']);
    $old = Customer::factory()->create(['created_at' => '2026-10-01 12:00:00']);
    $first = Customer::factory()->create(['created_at' => '2026-10-25 12:00:00']);
    $next = Customer::factory()->create(['created_at' => '2026-11-01 12:00:00']);
    $tariff = Tariff::factory()->create();
    $invoice = Invoice::factory()->for($first)->recycle($tariff)->create(['status' => 'issued', 'period_start' => '2026-10-25', 'period_end' => '2026-10-31', 'issued_at' => '2026-11-02 12:00:00', 'total_minor' => 100000]);
    Invoice::factory()->for($old)->recycle($tariff)->create(['status' => 'issued', 'billing_cycle' => 'monthly', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'total_minor' => 200000]);
    Invoice::factory()->for($next)->recycle($tariff)->create(['status' => 'issued', 'period_start' => '2026-11-01', 'period_end' => '2026-11-07', 'total_minor' => 400000]);
    Invoice::factory()->for($first)->recycle($tariff)->create(['status' => 'issued', 'period_start' => '2026-10-01', 'period_end' => '2026-10-24', 'active_period' => 'older', 'total_minor' => 50000]);
    Invoice::factory()->for($first)->recycle($tariff)->create(['status' => 'draft', 'period_end' => '2026-10-31', 'active_period' => 'draft', 'total_minor' => 70000]);
    Invoice::factory()->for($old)->recycle($tariff)->create(['status' => 'void', 'period_end' => '2026-10-31', 'active_period' => null, 'total_minor' => 80000]);
    $payment = Payment::factory()->for($first)->create(['received_on' => '2026-10-31', 'syp_minor' => 50000]);
    $invoice->allocations()->create(['payment_id' => $payment->id, 'amount_minor' => 25000]);
    Payment::factory()->for($old)->create(['received_on' => '2026-10-25', 'currency' => 'USD', 'amount_minor' => 100, 'exchange_rate' => '200.000000', 'syp_minor' => 20000]);
    Payment::factory()->for($first)->create(['received_on' => '2026-10-28', 'syp_minor' => 30000]);
    Payment::factory()->for($next)->create(['received_on' => '2026-11-02', 'syp_minor' => 60000]);
    Payment::factory()->for($first)->create(['received_on' => '2026-10-01', 'syp_minor' => 10000]);
    $reversed = Payment::factory()->for($first)->create(['received_on' => '2026-10-31', 'syp_minor' => 9000]);
    $reversed->reversal()->create(['user_id' => $user->id, 'reason' => 'Wrong receipt']);
    $invoice->allocations()->create(['payment_id' => $reversed->id, 'amount_minor' => 7500]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-25', 'amount_minor' => 4000, 'paid_at' => '2026-11-02 12:00:00', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-31', 'amount_minor' => 3000, 'paid_at' => '2026-10-31 12:00:00', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-24', 'amount_minor' => 2000, 'paid_at' => '2026-10-25 12:00:00', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-11-02', 'amount_minor' => 1000]);
    $filters = ['from' => '2026-10-25', 'to' => '2026-10-31', 'week_start' => '2026-10-25'];
    $this->actingAs($user);
    $response = $this->get(route('dashboard', $filters))->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->where('weekly.from', '2026-10-25')->where('weekly.to', '2026-10-31')->where('currentWeekStart', '2026-11-01')
        ->where('weekly.stats', ['newCustomers' => 1, 'issuedMinor' => 300000, 'receivedMinor' => 100000, 'incurredExpensesMinor' => 7000, 'paidExpensesMinor' => 5000, 'overallProfitMinor' => 293000, 'netCashMinor' => 95000])
        ->where('weekly.invoiceSummary.issued.count', 2)->where('weekly.invoiceSummary.draft.total_minor', 70000)->where('weekly.invoiceSummary.void.total_minor', 80000)
        ->where('stats.customers', 3)->where('stats.outstandingMinor', 725000)->where('stats.creditMinor', 145000)->where('stats.staffExpensesMinor', 1000)
        ->missing('weekly.stats.outstandingMinor')->missing('weekly.stats.creditMinor')->missing('weekly.stats.customers')->missing('weekly.stats.staffExpensesMinor'));
    $report = $this->get(route('reports.index', ['type' => 'weekly_profit', 'from' => '2026-10-25']))->assertOk()->inertiaProps('report.totals');
    foreach (['issuedMinor' => 'Invoice revenue', 'receivedMinor' => 'Payments received', 'incurredExpensesMinor' => 'Expenses incurred', 'paidExpensesMinor' => 'Expenses reimbursed', 'overallProfitMinor' => 'Profit', 'netCashMinor' => 'Net cash movement'] as $field => $label) {
        expect($response->inertiaProps('weekly.stats.'.$field))->toBe($report[$label]);
    }
    $changedWeek = $this->get(route('dashboard', [...$filters, 'week_start' => '2026-11-01']))->assertOk();
    foreach (['stats', 'invoiceSummary', 'filters', 'chartPeriods', 'topCustomers'] as $key) {
        expect($changedWeek->inertiaProps($key))->toBe($response->inertiaProps($key));
    }
    $changedWeek->assertInertia(fn (Assert $page) => $page->where('weekly.stats.issuedMinor', 400000)->where('weekly.stats.overallProfitMinor', 399000)->where('weekly.stats.netCashMinor', 56000)->where('weekly.stats.newCustomers', 1));
    $changedGeneral = $this->get(route('dashboard', [...$filters, 'from' => '2026-11-01', 'to' => '2026-11-07']))->assertOk();
    expect($changedGeneral->inertiaProps('weekly'))->toBe($response->inertiaProps('weekly'));
    $changedGeneral->assertInertia(fn (Assert $page) => $page->where('stats.overallProfitMinor', 399000)->where('stats.outstandingMinor', 725000)->where('stats.creditMinor', 145000)->where('stats.staffExpensesMinor', 1000));
    $allTime = $this->get(route('dashboard', ['week_start' => '2026-10-25']))->assertOk();
    $allTime->assertInertia(fn (Assert $page) => $page->where('stats.issuedMinor', 750000)->where('stats.overallProfitMinor', 740000)->where('stats.receivedMinor', 170000)->where('stats.netCashMinor', 161000));
});

test('dashboard defaults the week in the business timezone and permits custom seven-day periods', function (string $instant, string $from, string $to) {
    $this->travelTo(CarbonImmutable::parse($instant, 'UTC'));
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('weekly.from', $from)->where('weekly.to', $to)->where('currentWeekStart', $from)->where('weekly.stats.issuedMinor', 0));
    $this->get(route('dashboard', ['week_start' => '2026-12-30', 'week_end' => '2030-01-01']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('weekly.from', '2026-12-30')->where('weekly.to', '2027-01-05'));
})->with([
    ['2026-10-31 20:59:59', '2026-10-25', '2026-10-31'],
    ['2026-10-31 21:00:00', '2026-11-01', '2026-11-07'],
    ['2027-01-02 09:00:00', '2026-12-27', '2027-01-02'],
]);

test('every active role can read the weekly dashboard while the backup reminder remains owner-only', function (UserRole $role, string $locale) {
    $this->actingAs(User::factory()->create(['role' => $role, 'locale' => $locale]))->get(route('dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('locale', $locale)->has('weekly.stats')->where('backupStatus', fn ($value): bool => $role === UserRole::Owner ? $value !== null : $value === null));
})->with(UserRole::cases())->with(['en', 'ar']);

test('invalid dashboard weeks and general date ranges fail validation safely', function (mixed $week) {
    $this->actingAs(User::factory()->create());
    $this->get(route('dashboard', ['week_start' => $week]))->assertSessionHasErrors('week_start');
    $this->get(route('dashboard', ['from' => '2026-11-07', 'to' => '2026-11-01']))->assertSessionHasErrors('to');
})->with(['empty' => [''], 'bad day' => ['2026-02-30'], 'text' => ['invalid'], 'array' => [['2026-10-25']]]);
