<?php

use App\Actions\BuildReport;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StaffExpense;
use App\Models\Tariff;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('adjacent weekly reports count billing revenue once and reconcile every total with the combined period', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $tariff = Tariff::factory()->create();
    foreach ([['weekly', '2026-09-24', '2026-10-04', 100000], ['monthly', '2026-09-01', '2026-09-30', 200000], ['weekly', '2026-10-01', '2026-10-11', 300000]] as [$cycle, $start, $end, $amount]) {
        Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'billing_cycle' => $cycle, 'period_start' => $start, 'period_end' => $end, 'issued_at' => '2026-10-15 12:00:00', 'total_minor' => $amount]);
    }
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-04', 'amount_minor' => 3000, 'paid_at' => '2026-10-05 12:00:00', 'paid_by' => $user->id]);
    StaffExpense::factory()->for($user)->create(['spent_on' => '2026-10-05', 'amount_minor' => 4000]);
    Payment::factory()->create(['received_on' => '2026-10-04', 'amount_minor' => 60000, 'syp_minor' => 60000]);
    Payment::factory()->create(['received_on' => '2026-10-05', 'amount_minor' => 90000, 'syp_minor' => 90000]);
    $this->actingAs($user);
    $first = $this->get(route('reports.index', ['type' => 'weekly_profit', 'from' => '2026-09-28']))->assertOk()->inertiaProps('report.totals');
    $next = $this->get(route('reports.index', ['type' => 'weekly_profit', 'from' => '2026-10-05']))->assertOk()->inertiaProps('report.totals');
    expect($first)->toBe(['Invoice revenue' => 300000, 'Expenses incurred' => 3000, 'Profit' => 297000, 'Payments received' => 60000, 'Expenses reimbursed' => 0, 'Net cash movement' => 60000]);
    expect($next)->toBe(['Invoice revenue' => 300000, 'Expenses incurred' => 4000, 'Profit' => 296000, 'Payments received' => 90000, 'Expenses reimbursed' => 3000, 'Net cash movement' => 87000]);
    $combined = app(BuildReport::class)->handle(['type' => 'profit', 'from' => '2026-09-28', 'to' => '2026-10-11']);
    foreach ($combined['totals'] as $label => $amount) {
        expect($first[$label] + $next[$label])->toBe($amount);
    }
    foreach (['invoices', 'invoices_by_period', 'unpaid'] as $type) {
        $this->get(route('reports.index', ['type' => $type, 'from' => '2026-09-28', 'to' => '2026-10-04']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('report.rows.data', 2)->where('report.totals.Invoice revenue', 300000));
    }
    $this->get(route('invoices.index', ['from' => '2026-10-05', 'to' => '2026-10-11']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('invoices.data', 1)->where('invoiceSummary.issued.total_minor', 300000));
});

test('cash movement includes advances converted receipts and cancelled invoice payments and never depends on allocations', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $customer = Customer::factory()->create();
    $tariff = Tariff::factory()->create();
    $invoice = Invoice::factory()->recycle($tariff)->for($customer)->create(['status' => 'issued', 'total_minor' => 100000]);
    $cancelled = Invoice::factory()->recycle($tariff)->for($customer)->create(['status' => 'void', 'active_period' => null]);
    $usd = Payment::factory()->for($customer)->create(['received_on' => '2026-09-28', 'currency' => 'USD', 'amount_minor' => 200, 'syp_minor' => 20000, 'exchange_rate' => '100.000000']);
    Payment::factory()->create(['received_on' => '2026-09-29', 'amount_minor' => 60000, 'syp_minor' => 60000]);
    $released = Payment::factory()->for($customer)->create(['received_on' => '2026-09-30', 'amount_minor' => 12000, 'syp_minor' => 12000]);
    $cancelled->allocations()->create(['payment_id' => $released->id, 'amount_minor' => 12000]);
    $reversed = Payment::factory()->for($customer)->create(['received_on' => '2026-09-30', 'amount_minor' => 10000, 'syp_minor' => 10000]);
    $reversed->reversal()->create(['user_id' => $user->id, 'reason' => 'Incorrect receipt']);
    StaffExpense::factory()->for($user)->create(['amount_minor' => 5000, 'spent_on' => '2026-09-01', 'paid_at' => '2026-09-30 12:00:00', 'paid_by' => $user->id]);
    $filters = ['type' => 'profit', 'from' => '2026-09-28', 'to' => '2026-10-04'];
    $before = app(BuildReport::class)->handle($filters);
    expect($before['totals']['Payments received'])->toBe(92000);
    expect($before['totals']['Net cash movement'])->toBe(87000);
    $invoice->allocations()->create(['payment_id' => $usd->id, 'amount_minor' => 20000]);
    expect(app(BuildReport::class)->handle($filters)['totals'])->toBe($before['totals']);
    expect(app(BuildReport::class)->handle([...$filters, 'type' => 'collections'])['totals']['Payments received'])->toBe(92000);
    $this->actingAs($user)->get(route('dashboard', $filters))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('stats.receivedMinor', 92000)->where('stats.netCashMinor', 87000));
    $csv = $this->get(route('reports.export', $filters))->assertOk()->streamedContent();
    expect($csv)->toContain('"Payments received",920.00', '"Net cash movement",870.00')->not->toContain('Allocated invoice payments', 'Cash-basis profit');
});
