<?php

use App\Actions\IssueInvoice;
use App\Actions\RecordPayment;
use App\Actions\SaveInvoice;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use App\Repositories\BillingRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

function paymentData(Customer $customer, array $changes = []): array
{
    return ['customer_id' => $customer->id, 'currency' => 'SYP', 'amount' => '100', 'received_on' => '2026-10-01', 'request_key' => (string) Str::uuid(), ...$changes];
}
function paymentInvoice(User $user, Customer $customer, string $period = '2026-09', string $reading = '10'): Invoice
{
    return app(IssueInvoice::class)->handle($user, app(SaveInvoice::class)->handle($user, ['customer_id' => $customer->id, 'billing_cycle' => 'monthly', 'period_start' => $period.'-01', 'period_end' => Carbon::parse($period.'-01')->endOfMonth()->toDateString(), 'reading_on' => $period.'-01', 'current_reading' => $reading]));
}

test('overpayments allocate oldest first and credit is used by future invoices', function () {
    $user = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $first = paymentInvoice($user, $customer);
    $this->actingAs($user)->post(route('payments.store'), paymentData($customer, ['amount' => '1000']))->assertSessionHasNoErrors();
    $payment = Payment::query()->sole();
    expect($payment->number)->toBe('REC-000001');
    expect(app(BillingRepository::class)->allocated($first->id))->toBe(75000);
    expect(app(BillingRepository::class)->balance($customer->id))->toBe(-25000);
    $second = paymentInvoice($user, $customer, '2026-10', '20');
    expect(app(BillingRepository::class)->allocated($second->id))->toBe(25000);
    expect(app(BillingRepository::class)->balance($customer->id))->toBe(50000);
    $this->assertDatabaseCount('payment_allocations', 2);
});

test('USD conversion stores its explicit historical rate with half up rounding', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    $this->actingAs($user)->post(route('payments.store'), paymentData($customer, ['currency' => 'USD', 'amount' => '0.01', 'exchange_rate' => '1.5']))->assertSessionHasNoErrors();
    $payment = Payment::query()->sole();
    expect($payment->amount_minor)->toBe(1);
    expect($payment->syp_minor)->toBe(2);
    expect($payment->exchange_rate)->toBe('1.500000');
});

test('invalid payments leave no payment or allocation records', function (array $changes, string $field) {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    $this->actingAs($user)->post(route('payments.store'), paymentData($customer, $changes))->assertSessionHasErrors($field);
    $this->assertDatabaseCount('payments', 0);
    $this->assertDatabaseCount('payment_allocations', 0);
})->with([
    [['currency' => 'USD'], 'exchange_rate'], [['currency' => 'USD', 'exchange_rate' => '0'], 'exchange_rate'],
    [['amount' => '0'], 'amount'], [['amount' => '-1'], 'amount'], [['amount' => '1.001'], 'amount'],
    [['amount' => '1e3'], 'amount'], [['currency' => 'EUR'], 'currency'],
    [['currency' => 'USD', 'exchange_rate' => '0.000001', 'amount' => '0.01'], 'amount'],
]);

test('retrying a payment submission cannot collect twice', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    $data = paymentData($customer);
    $this->actingAs($user)->post(route('payments.store'), $data)->assertSessionHasNoErrors();
    $this->post(route('payments.store'), $data)->assertSessionHasNoErrors();
    $this->post(route('payments.store'), [...$data, 'amount' => '101'])->assertSessionHasErrors('amount');
    $this->assertDatabaseCount('payments', 1);
    expect(app(BillingRepository::class)->balance($customer->id))->toBe(-10000);
});

test('reversal preserves records and restores balances and invoice amounts due', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $invoice = paymentInvoice($user, $customer);
    $this->actingAs($user)->post(route('payments.store'), paymentData($customer, ['amount' => '25']))->assertSessionHasNoErrors();
    $payment = Payment::query()->sole();
    $this->post(route('payments.reverse', $payment), ['reason' => 'Wrong receipt'])->assertSessionHasNoErrors();
    expect(app(BillingRepository::class)->allocated($invoice->id))->toBe(0);
    expect(app(BillingRepository::class)->balance($customer->id))->toBe(75000);
    $this->assertDatabaseCount('payments', 1);
    $this->assertDatabaseCount('payment_allocations', 1);
    $this->assertDatabaseCount('payment_reversals', 1);
    $this->post(route('payments.reverse', $payment), ['reason' => 'Again'])->assertSessionHasErrors('payment');
});

test('paid invoices require payment reversals before correction', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $invoice = paymentInvoice($user, $customer);
    $this->actingAs($user)->post(route('payments.store'), paymentData($customer, ['amount' => '25']))->assertSessionHasNoErrors();
    $this->post(route('invoices.replace', $invoice), ['current_reading' => '11', 'reason' => 'Correct'])->assertSessionHasErrors('invoice');
    expect($invoice->refresh()->status)->toBe('issued');
});

test('auditors cannot record or reverse payments', function () {
    $user = User::factory()->create();
    $payment = Payment::factory()->create();
    $this->actingAs($user)->get(route('payments.show', $payment))->assertOk();
    $this->post(route('payments.store'), paymentData($payment->customer))->assertForbidden();
    $this->post(route('payments.reverse', $payment), ['reason' => 'No'])->assertForbidden();
    $this->assertDatabaseCount('payment_reversals', 0);
});

test('a failed payment audit rolls back the payment and receipt number', function () {
    $customer = Customer::factory()->create();
    $actor = User::factory()->make(['id' => 9999]);
    $data = ['customer_id' => $customer->id, 'currency' => 'SYP', 'amount' => '100', 'exchange_rate' => null, 'received_on' => '2026-10-01', 'notes' => null, 'request_key' => (string) Str::uuid()];
    expect(fn () => app(RecordPayment::class)->handle($actor, $data))->toThrow(QueryException::class);
    $this->assertDatabaseCount('payments', 0);
    expect(BusinessSetting::current()->next_receipt_number)->toBe(1);
});
