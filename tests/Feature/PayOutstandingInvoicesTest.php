<?php

use App\Actions\PayOutstandingInvoices;
use App\Actions\RecordPayment;
use App\Actions\ReversePayment;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use App\Repositories\BillingRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('owners and accountants settle every issued invoice and immediately see zero outstanding', function (UserRole $role) {
    $this->freezeTime();
    $actor = User::factory()->create(['role' => $role]);
    $customer = Customer::factory()->create();
    $inactive = Customer::factory()->inactive()->create();
    $tariff = Tariff::factory()->create();
    $first = Invoice::factory()->recycle($tariff)->for($customer)->create(['status' => 'issued']);
    $second = Invoice::factory()->recycle($tariff)->for($customer)->create(['status' => 'issued', 'active_period' => 'second', 'period_start' => '2026-10-01', 'period_end' => '2026-10-07']);
    $third = Invoice::factory()->recycle($tariff)->for($inactive)->create(['status' => 'issued']);
    Invoice::factory()->recycle($tariff)->for($customer)->create(['active_period' => 'draft']);
    Invoice::factory()->recycle($tariff)->for($customer)->create(['status' => 'void', 'active_period' => null]);
    app(RecordPayment::class)->handle($actor, ['customer_id' => $customer->id, 'currency' => 'SYP', 'amount' => '25.01', 'exchange_rate' => null, 'received_on' => now()->toDateString(), 'notes' => null, 'request_key' => (string) Str::uuid()]);

    $this->actingAs($actor)->get(route('payments.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('outstandingMinor', 222499));
    $this->post(route('payments.pay-all'))->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

    $records = app(BillingRepository::class);
    expect($records->allocated($first->id))->toBe(75000);
    expect($records->allocated($second->id))->toBe(75000);
    expect($records->allocated($third->id))->toBe(75000);
    expect($records->balance($customer->id))->toBe(0);
    expect($records->balance($inactive->id))->toBe(0);
    expect(Payment::query()->orderBy('id')->pluck('syp_minor')->all())->toBe([2501, 147499, 75000]);
    $this->assertDatabaseHas('payments', ['currency' => 'SYP', 'exchange_rate' => null, 'received_on' => now()->toDateString()]);
    $this->assertDatabaseHas('audit_events', ['action' => 'payment.recorded', 'user_id' => $actor->id]);
    $this->get(route('dashboard', ['from' => '2020-01-01', 'to' => '2020-01-31']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('stats.outstandingMinor', 0));
    $this->post(route('payments.pay-all'))->assertRedirect(route('dashboard'));
    $this->assertDatabaseCount('payments', 3);
})->with([UserRole::Owner, UserRole::Accountant]);

test('bulk settlement preserves customer credit and ignores reversed payments', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $credited = Customer::factory()->create();
    $unpaid = Customer::factory()->create();
    $tariff = Tariff::factory()->create();
    Invoice::factory()->recycle($tariff)->for($credited)->create(['status' => 'issued']);
    $invoice = Invoice::factory()->recycle($tariff)->for($unpaid)->create(['status' => 'issued']);
    $credit = Payment::factory()->for($credited)->create(['amount_minor' => 100000, 'syp_minor' => 100000]);
    $reversed = Payment::factory()->for($unpaid)->create();
    app(ReversePayment::class)->handle($actor, $reversed, 'Wrong receipt');

    $this->actingAs($actor)->post(route('payments.pay-all'))->assertSessionHasNoErrors();

    expect(app(BillingRepository::class)->balance($credited->id))->toBe(-25000);
    expect(app(BillingRepository::class)->allocated($invoice->id))->toBe(75000);
    expect($credit->refresh()->syp_minor)->toBe(100000);
    $this->assertDatabaseCount('payments', 3);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.outstandingMinor', 0)->where('stats.creditMinor', 25000));
});

test('bulk invoice settlement requires login and rejects auditors without financial changes', function () {
    Invoice::factory()->create(['status' => 'issued']);
    $this->post(route('payments.pay-all'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->post(route('payments.pay-all'))->assertForbidden();
    $this->assertDatabaseCount('payments', 0);
    $this->assertDatabaseCount('payment_allocations', 0);
    $this->assertDatabaseCount('audit_events', 0);
});

test('a later failed bulk receipt rolls back earlier payments allocations audits and numbering', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $tariff = Tariff::factory()->create();
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued']);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued']);
    Payment::factory()->create(['number' => 'REC-000002']);
    BusinessSetting::current();

    expect(fn () => app(PayOutstandingInvoices::class)->handle($actor))->toThrow(QueryException::class);

    $this->assertDatabaseCount('payments', 1);
    $this->assertDatabaseCount('payment_allocations', 0);
    $this->assertDatabaseCount('audit_events', 0);
    expect(BusinessSetting::current()->next_receipt_number)->toBe(1);
});
