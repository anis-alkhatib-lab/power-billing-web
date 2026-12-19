<?php

use App\Actions\BuildReport;
use App\Actions\IssueInvoice;
use App\Actions\RecordPayment;
use App\Actions\ReversePayment;
use App\Actions\SaveInvoice;
use App\Models\Customer;
use App\Models\Tariff;
use App\Models\User;
use App\Repositories\BillingRepository;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('reports and CSV reconcile payments invoices reversals and balances', function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->startOfDay());
    $user = User::factory()->create(['locale' => 'en']);
    $customer = Customer::factory()->create(['name' => '=DANGEROUS()']);
    Tariff::factory()->create();
    $invoice = app(IssueInvoice::class)->handle($user, app(SaveInvoice::class)->handle($user, ['customer_id' => $customer->id, 'billing_cycle' => 'monthly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'reading_on' => '2026-09-30', 'current_reading' => '10']));
    $payment = app(RecordPayment::class)->handle($user, ['customer_id' => $customer->id, 'amount' => '25', 'currency' => 'SYP', 'exchange_rate' => null, 'received_on' => '2026-10-10', 'notes' => null, 'request_key' => (string) Str::uuid()]);
    $report = app(BuildReport::class)->handle(['type' => 'unpaid', 'customer_id' => $customer->id]);
    expect($report['totals']['Outstanding invoice balance'])->toBe(72500);
    $statement = app(BuildReport::class)->handle(['type' => 'statement', 'customer_id' => $customer->id]);
    expect($statement['totals']['Closing balance'])->toBe(app(BillingRepository::class)->balance($customer->id));
    $response = $this->actingAs($user)->get(route('reports.export', ['type' => 'unpaid']));
    $response->assertOk();
    expect($response->streamedContent())->toContain("'=DANGEROUS()", '725.00', '750.00');
    app(ReversePayment::class)->handle($user, $payment, 'Correction');
    $statement = app(BuildReport::class)->handle(['type' => 'statement', 'customer_id' => $customer->id]);
    expect($statement['totals']['Closing balance'])->toBe(75000);
    expect($statement['rows'])->toHaveCount(3);
    expect(app(BuildReport::class)->handle(['type' => 'collections'])['totals']['Payments received'])->toBe(0);
});

test('statement date filters retain the opening balance and isolate the customer', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    app(RecordPayment::class)->handle($user, ['customer_id' => $customer->id, 'amount' => '25', 'currency' => 'SYP', 'exchange_rate' => null, 'received_on' => '2026-09-01', 'notes' => null, 'request_key' => (string) Str::uuid()]);
    $other = Customer::factory()->create();
    app(RecordPayment::class)->handle($user, ['customer_id' => $other->id, 'amount' => '100', 'currency' => 'SYP', 'exchange_rate' => null, 'received_on' => '2026-09-01', 'notes' => null, 'request_key' => (string) Str::uuid()]);
    $report = app(BuildReport::class)->handle(['type' => 'statement', 'customer_id' => $customer->id, 'from' => '2026-10-01']);
    expect($report['totals']['Opening balance'])->toBe(-2500);
    expect($report['totals']['Closing balance'])->toBe(-2500);
    expect($report['rows'])->toBe([]);
});

test('report validation rejects unknown types and statements without a customer', function () {
    $this->actingAs(User::factory()->create())->get(route('reports.index', ['type' => 'bad']))->assertSessionHasErrors('type');
    $this->get(route('reports.index', ['type' => 'statement']))->assertSessionHasErrors('customer_id');
    $this->get(route('reports.index', ['to' => '2026-10-01']))->assertOk();
});

test('auditors can view and export reports while guests must log in', function () {
    $customer = Customer::factory()->create(['name' => 'مشترك تجريبي', 'phone' => '0999123456']);
    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $this->get(route('reports.export'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('reports.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('reports/index')
        ->where('customers.0.id', $customer->id)->where('customers.0.name', 'مشترك تجريبي')->where('customers.0.code', $customer->code)->where('customers.0.phone', '0999123456'));
    $this->get(route('reports.export'))->assertOk();
});
