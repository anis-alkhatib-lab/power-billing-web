<?php

use App\Actions\RecordPayment;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\StaffExpense;
use App\Models\Tariff;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('daily weekly and monthly charts include selected days and reconcile cash and incurred expenses', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    $tariff = Tariff::factory()->create();
    Invoice::factory()->recycle($tariff)->for($customer)->create(['status' => 'issued', 'issued_at' => '2026-09-30 23:59:59', 'period_start' => '2026-09-30', 'period_end' => '2026-09-30', 'total_minor' => 10000]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'issued_at' => '2026-10-04 23:59:59', 'period_start' => '2026-10-04', 'period_end' => '2026-10-04', 'total_minor' => 6000]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'issued_at' => '2026-10-05 00:00:00', 'period_start' => '2026-10-05', 'period_end' => '2026-10-05', 'total_minor' => 4000]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'issued_at' => '2026-09-29 23:59:59', 'period_start' => '2026-09-29', 'period_end' => '2026-09-29', 'total_minor' => 9900]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'issued_at' => '2026-10-07 00:00:00', 'period_start' => '2026-10-07', 'period_end' => '2026-10-07', 'total_minor' => 9900]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-09-30', 'amount_minor' => 2000, 'paid_at' => '2026-10-05 00:00:00', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-04', 'amount_minor' => 1000]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-09-29', 'amount_minor' => 3000, 'paid_at' => '2026-10-04 23:59:59', 'paid_by' => $user->id]);
    app(RecordPayment::class)->handle($user, ['customer_id' => $customer->id, 'amount' => '30', 'currency' => 'SYP', 'exchange_rate' => null, 'received_on' => '2026-10-04', 'notes' => null, 'request_key' => (string) Str::uuid()]);
    app(RecordPayment::class)->handle($user, ['customer_id' => $customer->id, 'amount' => '20', 'currency' => 'SYP', 'exchange_rate' => null, 'received_on' => '2026-10-05', 'notes' => null, 'request_key' => (string) Str::uuid()]);

    $response = $this->actingAs($user)->get(route('dashboard', ['from' => '2026-09-30', 'to' => '2026-10-06']));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')
        ->has('chartPeriods.daily', 7)
        ->where('chartPeriods.daily.0.date', '2026-09-30')->where('chartPeriods.daily.0.overall_profit_minor', 8000)->where('chartPeriods.daily.0.incurred_expenses_minor', 2000)
        ->where('chartPeriods.daily.1.date', '2026-10-01')->where('chartPeriods.daily.1.overall_profit_minor', 0)->where('chartPeriods.daily.1.incurred_expenses_minor', 0)
        ->where('chartPeriods.daily.4.date', '2026-10-04')->where('chartPeriods.daily.4.overall_profit_minor', 5000)->where('chartPeriods.daily.4.received_minor', 3000)->where('chartPeriods.daily.4.paid_expenses_minor', 3000)
        ->where('chartPeriods.daily.6.date', '2026-10-06')->where('chartPeriods.daily.6.overall_profit_minor', 0)
        ->has('chartPeriods.weekly', 2)
        ->where('chartPeriods.weekly.0.date', '2026-09-27')->where('chartPeriods.weekly.0.start_date', '2026-09-30')->where('chartPeriods.weekly.0.end_date', '2026-10-03')
        ->where('chartPeriods.weekly.0.overall_profit_minor', 8000)->where('chartPeriods.weekly.0.incurred_expenses_minor', 2000)->where('chartPeriods.weekly.0.net_cash_minor', 0)
        ->where('chartPeriods.weekly.1.date', '2026-10-04')->where('chartPeriods.weekly.1.end_date', '2026-10-06')
        ->where('chartPeriods.weekly.1.overall_profit_minor', 9000)->where('chartPeriods.weekly.1.received_minor', 5000)->where('chartPeriods.weekly.1.paid_expenses_minor', 5000)
        ->has('chartPeriods.monthly', 2)
        ->where('chartPeriods.monthly.0.overall_profit_minor', 8000)->where('chartPeriods.monthly.0.start_date', '2026-09-30')
        ->where('chartPeriods.monthly.1.overall_profit_minor', 9000)->where('chartPeriods.monthly.1.incurred_expenses_minor', 1000)->where('chartPeriods.monthly.1.received_minor', 5000)->where('chartPeriods.monthly.1.paid_expenses_minor', 5000)
        ->where('stats.overallProfitMinor', 17000)->where('stats.netCashMinor', 0)->where('stats.paidExpensesMinor', 5000));
});

test('charts retain zero periods losses and a single day range', function () {
    $user = User::factory()->create();
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-05', 'amount_minor' => 1500]);

    $response = $this->actingAs($user)->get(route('dashboard', ['from' => '2026-10-05', 'to' => '2026-10-05']));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')
        ->has('chartPeriods.daily', 1)->where('chartPeriods.daily.0.overall_profit_minor', -1500)->where('chartPeriods.daily.0.incurred_expenses_minor', 1500)
        ->has('chartPeriods.weekly', 1)->where('chartPeriods.weekly.0.start_date', '2026-10-05')->where('chartPeriods.weekly.0.end_date', '2026-10-05')
        ->has('chartPeriods.monthly', 1)->where('chartPeriods.monthly.0.overall_profit_minor', -1500)->where('stats.paidExpensesMinor', 0));
    $this->get(route('dashboard', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('chartPeriods.daily', 31)->has('chartPeriods.weekly', 5)->has('chartPeriods.monthly', 1)->where('chartPeriods.monthly.0.overall_profit_minor', 0)->where('chartPeriods.monthly.0.incurred_expenses_minor', 0)->where('stats.paidExpensesMinor', 0));
});

test('unbounded charts use the first and last activity and empty data has no artificial dates', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('chartPeriods.daily', 0)->has('chartPeriods.weekly', 0)->has('chartPeriods.monthly', 0));
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-01', 'amount_minor' => 1000]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-03', 'amount_minor' => 2000]);

    $response = $this->get(route('dashboard'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->has('chartPeriods.daily', 3)
        ->where('chartPeriods.daily.0.date', '2026-10-01')->where('chartPeriods.daily.1.overall_profit_minor', 0)->where('chartPeriods.daily.2.date', '2026-10-03'));
});
