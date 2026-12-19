<?php

use App\Actions\InvoiceCalculator;
use App\Actions\IssueInvoice;
use App\Actions\SaveInvoice;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function billingData(Customer $customer, array $changes = []): array
{
    $month = $changes['period'] ?? '2026-09';
    unset($changes['period']);

    return ['customer_id' => $customer->id, 'billing_cycle' => 'monthly', 'period_start' => $month.'-01', 'period_end' => Carbon::parse($month.'-01')->endOfMonth()->toDateString(), 'reading_on' => '2026-09-30', 'current_reading' => '10', ...$changes];
}
function billingDraft(User $user, Customer $customer, array $changes = []): Invoice
{
    return app(SaveInvoice::class)->handle($user, billingData($customer, $changes));
}

test('new invoice shows the selected customers latest valid issued reading', function () {
    $user = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create(['opening_reading' => '5']);
    $tariff = Tariff::factory()->create();
    Invoice::factory()->state(['tariff_id' => $tariff->id])->for($customer)->create(['status' => 'issued', 'period_end' => '2026-09-30', 'calculation' => ['current_reading' => '90.125']]);
    Invoice::factory()->state(['tariff_id' => $tariff->id])->for($customer)->create(['status' => 'issued', 'period_end' => '2026-09-23', 'active_period' => 'older', 'calculation' => ['current_reading' => '10.000']]);
    Invoice::factory()->state(['tariff_id' => $tariff->id])->for($customer)->create(['status' => 'draft', 'period_end' => '2026-10-07', 'active_period' => 'draft', 'calculation' => ['current_reading' => '100.000']]);
    Invoice::factory()->state(['tariff_id' => $tariff->id])->for($customer)->create(['status' => 'void', 'period_end' => '2026-10-14', 'active_period' => null, 'calculation' => ['current_reading' => '110.000']]);
    Invoice::factory()->state(['tariff_id' => $tariff->id])->create(['status' => 'issued', 'period_end' => '2026-10-21', 'calculation' => ['current_reading' => '500.000']]);

    $this->actingAs($user)->get(route('invoices.create', ['customer_id' => $customer->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('invoices/form')
        ->where('customerId', $customer->id)
        ->where('lastReading', '90.125'));
});

test('new invoice shows opening readings for the default and newly selected customer', function () {
    $user = User::factory()->create(['role' => UserRole::Accountant]);
    $first = Customer::factory()->create(['name' => 'Alice', 'opening_reading' => '5.125']);
    $second = Customer::factory()->create(['name' => 'Bob', 'opening_reading' => '42.750']);

    $this->actingAs($user)->get(route('invoices.create'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('customerId', $first->id)
        ->where('lastReading', '5.125'));
    $this->get(route('invoices.create', ['customer_id' => $second->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('customerId', $second->id)
        ->where('lastReading', '42.750'));
});

test('new invoice has no last reading when there are no active customers', function () {
    $user = User::factory()->create(['role' => UserRole::Accountant]);
    Customer::factory()->inactive()->create(['opening_reading' => '99']);

    $this->actingAs($user)->get(route('invoices.create'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('customerId', 0)
        ->where('lastReading', null));
});

test('invoice calculations use exact rounding and discount both charges', function () {
    $result = (new InvoiceCalculator)->calculate('0', '0.333', '1.001', '2.50', '5.00', 'percentage', '10');
    expect($result)->toMatchArray(['energy_minor' => 83, 'subscription_minor' => 501, 'discount_minor' => 58, 'total_minor' => 75000]);
    $fixed = (new InvoiceCalculator)->calculate('4326', '4358', '25', '180', '50', 'fixed', '10.25');
    expect($fixed['total_minor'])->toBe(699975);
});

test('issuing freezes details and assigns a unique number and due date', function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->startOfDay());
    $user = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create(['name' => 'Original']);
    Tariff::factory()->create();
    $this->actingAs($user)->post(route('invoices.store'), billingData($customer))->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors();

    expect($invoice->refresh())->toMatchArray(['status' => 'issued', 'number' => 'INV-000001', 'due_on' => '2026-10-24', 'total_minor' => 75000]);
    $customer->update(['name' => 'Changed']);
    expect($invoice->refresh()->customer_snapshot['name'])->toBe('Original');
    expect(fn () => $invoice->update(['total_minor' => 1]))->toThrow(MassAssignmentException::class);
    $invoice->total_minor = 1;
    expect(fn () => $invoice->save())->toThrow(LogicException::class);
    $this->assertDatabaseHas('audit_events', ['action' => 'invoice.issued', 'record_id' => $invoice->id]);
});

test('auditors cannot write invoices or tariffs', function () {
    $user = User::factory()->create();
    $invoice = Invoice::factory()->create();
    $this->actingAs($user)->get(route('invoices.index'))->assertOk();
    $this->get(route('invoices.create'))->assertForbidden();
    $this->post(route('invoices.store'), billingData($invoice->customer))->assertForbidden();
    $this->post(route('invoices.issue', $invoice))->assertForbidden();
    $this->post(route('tariffs.store'), [])->assertForbidden();
    expect($invoice->refresh()->status)->toBe('draft');
});

test('overlapping active billing periods are rejected including drafts', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    billingDraft($user, $customer);
    $this->actingAs($user)->post(route('invoices.store'), billingData($customer))->assertSessionHasErrors('period_start');
    $this->assertDatabaseCount('invoices', 1);
});

test('invalid readings dates and missing tariffs do not create drafts', function (array $changes, string $field) {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create(['opening_reading' => '5']);
    Tariff::factory()->create();
    $this->actingAs($user)->post(route('invoices.store'), billingData($customer, $changes))->assertSessionHasErrors($field);
    $this->assertDatabaseCount('invoices', 0);
})->with([
    [['current_reading' => '4.999'], 'current_reading'],
    [['current_reading' => '-1'], 'current_reading'],
    [['current_reading' => '1e4'], 'current_reading'],
    [['current_reading' => '10.0001'], 'current_reading'],
    [['reading_on' => '2026-08-31'], 'reading_on'],
    [['period' => '2025-12', 'reading_on' => '2025-12-31'], 'period_start'],
]);

test('a stale draft must be saved and reviewed again before issue', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $draft = billingDraft($user, $customer);
    $customer->update(['amperes' => '20']);
    $this->actingAs($user)->post(route('invoices.issue', $draft))->assertSessionHasErrors('invoice');
    expect($draft->refresh()->status)->toBe('draft');
    expect(BusinessSetting::current()->next_invoice_number)->toBe(1);
    expect($draft->total_minor)->toBe(75000);
});

test('previous readings come from the latest issued invoice and older periods cannot be inserted', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $first = app(IssueInvoice::class)->handle($user, billingDraft($user, $customer));
    $second = billingDraft($user, $customer, ['period' => '2026-10', 'reading_on' => '2026-10-01', 'current_reading' => '12']);
    expect($second->calculation['previous_reading'])->toBe('10.000');
    expect($second->calculation['consumption'])->toBe('2.000');
    $this->actingAs($user)->post(route('invoices.store'), billingData($customer, ['period' => '2026-08', 'reading_on' => '2026-08-31']))->assertSessionHasErrors('period_start');
    $this->put(route('customers.update', $customer), [...$customer->only(['name', 'category', 'address', 'amperes', 'discount_type', 'discount_value', 'service_started_on', 'status', 'opening_reading', 'opening_reading_on']), 'opening_reading' => '1'])->assertSessionHasErrors('opening_reading');
});

test('replacement preserves the original and its rates while updating the reading chain', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $invoice = app(IssueInvoice::class)->handle($user, billingDraft($user, $customer));
    $customer->update(['amperes' => '99']);
    $this->actingAs($user)->post(route('invoices.replace', $invoice), ['current_reading' => '11', 'reason' => 'Meter transcription'])->assertSessionHasNoErrors();
    $replacement = Invoice::query()->where('replaces_invoice_id', $invoice->id)->sole();
    expect($invoice->refresh()->status)->toBe('void');
    expect($invoice->total_minor)->toBe(75000);
    expect($replacement->number)->toBe('INV-000002');
    expect($replacement->total_minor)->toBe(75000);
    expect($replacement->calculation['amperes'])->toBe('10.000');
});

test('a failed correction leaves the issued invoice and numbering intact', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create(['opening_reading' => '5']);
    Tariff::factory()->create();
    $invoice = app(IssueInvoice::class)->handle($user, billingDraft($user, $customer));
    $this->actingAs($user)->post(route('invoices.replace', $invoice), ['current_reading' => '4', 'reason' => 'Mistake'])->assertSessionHasErrors('current_reading');
    expect($invoice->refresh()->status)->toBe('issued');
    expect(BusinessSetting::current()->next_invoice_number)->toBe(2);
    $this->assertDatabaseCount('invoices', 1);
});

test('effective tariffs are selected by period start and cannot rewrite issued periods', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    Tariff::factory()->create(['effective_on' => '2026-10-01', 'energy_rate' => '3']);
    $invoice = app(IssueInvoice::class)->handle($user, billingDraft($user, $customer));
    expect($invoice->calculation['energy_rate'])->toBe('2.50');
    $next = billingDraft($user, $customer, ['period' => '2026-10', 'reading_on' => '2026-10-01', 'current_reading' => '20']);
    expect($next->calculation['energy_rate'])->toBe('3.00');
    $this->actingAs($user)->post(route('tariffs.store'), ['effective_on' => '2026-08-01', 'energy_rate' => '9', 'ampere_rate' => '9'])->assertSessionHasErrors('effective_on');
});

test('failed audit persistence rolls back invoice issuance and number allocation', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $draft = billingDraft($user, $customer);
    $missingActor = User::factory()->make(['id' => 99999]);
    expect(fn () => app(IssueInvoice::class)->handle($missingActor, $draft))->toThrow(QueryException::class);
    expect($draft->refresh()->status)->toBe('draft');
    expect(BusinessSetting::current()->next_invoice_number)->toBe(1);
});

test('customer rate overrides apply independently including zero and retain tariff fallback', function (?string $energy, ?string $ampere, int $subtotalMinor) {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create(['energy_rate' => $energy, 'ampere_rate' => $ampere]);
    Tariff::factory()->create();
    $this->actingAs($actor)->post(route('invoices.store'), billingData($customer))->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    expect($invoice->total_minor)->toBe(75000);
    expect($invoice->calculation['energy_minor'] + $invoice->calculation['subscription_minor'])->toBe($subtotalMinor);
    expect($invoice->calculation['energy_rate'])->toBe($energy === null ? '2.50' : $energy.'.00');
    expect($invoice->calculation['ampere_rate'])->toBe($ampere === null ? '5.00' : $ampere.'.00');
})->with([
    'settings only' => [null, null, 7500],
    'energy override' => ['3', null, 8000],
    'ampere override' => [null, '7', 9500],
    'both overrides' => ['3', '7', 10000],
    'zero energy' => ['0', null, 5000],
    'zero ampere' => [null, '0', 2500],
    'both zero' => ['0', '0', 0],
]);

test('override rates participate in discounts and remain frozen on issued and replacement invoices', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create(['energy_rate' => '3', 'ampere_rate' => '7', 'discount_type' => 'percentage', 'discount_value' => '10']);
    Tariff::factory()->create();
    $invoice = app(IssueInvoice::class)->handle($actor, billingDraft($actor, $customer));
    expect($invoice->total_minor)->toBe(75000);
    $customer->update(['energy_rate' => '99', 'ampere_rate' => '99']);

    $this->actingAs($actor)->post(route('invoices.replace', $invoice), ['current_reading' => '11', 'reason' => 'Correct reading'])->assertSessionHasNoErrors();
    $replacement = Invoice::query()->where('replaces_invoice_id', $invoice->id)->sole();
    expect($invoice->refresh()->total_minor)->toBe(75000);
    expect($replacement->calculation)->toMatchArray(['energy_rate' => '3.00', 'ampere_rate' => '7.00', 'discount_minor' => 1030, 'total_minor' => 75000]);
});

test('a changed customer rate requires reviewing the draft again before issuance', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $draft = billingDraft($actor, $customer);
    $customer->update(['energy_rate' => '0']);

    $this->actingAs($actor)->post(route('invoices.issue', $draft))->assertSessionHasErrors('invoice');
    expect($draft->refresh())->toMatchArray(['status' => 'draft', 'total_minor' => 75000]);
    $this->put(route('invoices.update', $draft), billingData($customer))->assertSessionHasNoErrors();
    $this->post(route('invoices.issue', $draft))->assertSessionHasNoErrors();
    expect($draft->refresh())->toMatchArray(['status' => 'issued', 'total_minor' => 75000]);
});
