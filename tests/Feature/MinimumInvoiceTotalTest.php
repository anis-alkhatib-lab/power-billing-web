<?php

use App\Actions\InvoiceCalculator;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use App\Repositories\BillingRepository;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

test('the invoice minimum applies after fixed and percentage discounts without changing charge details', function (string $rate, string $discountType, string $discountValue, int $energyMinor, int $discountMinor, int $totalMinor) {
    $calculation = (new InvoiceCalculator)->calculate('0', '1', '1', $rate, '0', $discountType, $discountValue);

    expect($calculation)->toMatchArray(['energy_minor' => $energyMinor, 'subscription_minor' => 0, 'discount_minor' => $discountMinor, 'total_minor' => $totalMinor]);
})->with([
    'zero charges' => ['0', 'none', '0', 0, 0, 75000],
    'one cent below minimum' => ['749.99', 'none', '0', 74999, 0, 75000],
    'exact minimum' => ['750', 'none', '0', 75000, 0, 75000],
    'one cent above minimum' => ['750.01', 'none', '0', 75001, 0, 75001],
    'fixed discount below minimum' => ['900', 'fixed', '200', 90000, 20000, 75000],
    'fixed discount at minimum' => ['900', 'fixed', '150', 90000, 15000, 75000],
    'fixed discount above minimum' => ['900', 'fixed', '149.99', 90000, 14999, 75001],
    'percentage below minimum' => ['900', 'percentage', '20', 90000, 18000, 75000],
    'percentage at minimum' => ['1000', 'percentage', '25', 100000, 25000, 75000],
    'percentage above minimum' => ['1000', 'percentage', '24.99', 100000, 24990, 75010],
    'full discount' => ['1000', 'percentage', '100', 100000, 100000, 75000],
]);

test('invalid readings and excessive discounts are still rejected before applying the minimum', function (string $previous, string $reading, string $discount, string $field) {
    expect(fn () => (new InvoiceCalculator)->calculate($previous, $reading, '1', '10', '0', 'fixed', $discount))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey($field));
})->with([
    'decreasing reading' => ['2', '1', '0', 'current_reading'],
    'discount exceeds charges' => ['0', '1', '10.01', 'current_reading'],
]);

test('weekly and monthly invoices save issue print and account for the minimum after discount', function (string $cycle) {
    $actor = User::factory()->create(['role' => UserRole::Accountant, 'locale' => 'en']);
    $customer = Customer::factory()->create(['discount_type' => 'percentage', 'discount_value' => '20']);
    Tariff::factory()->create(['energy_rate' => '50', 'ampere_rate' => '10']);

    $this->actingAs($actor)->post(route('invoices.store'), [
        'customer_id' => $customer->id, 'billing_cycle' => $cycle,
        'period_start' => '2026-09-01', 'period_end' => '2026-09-07',
        'reading_on' => '2026-09-07', 'current_reading' => '15',
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::query()->sole();
    expect($invoice->calculation)->toMatchArray(['energy_minor' => 75000, 'subscription_minor' => 10000, 'discount_minor' => 17000, 'total_minor' => 75000]);
    $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'total_minor' => 75000, 'status' => 'draft']);
    $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'total_minor' => 75000, 'status' => 'issued']);
    expect(app(BillingRepository::class)->balance($customer->id))->toBe(75000);
    $this->get(route('receipts.show', [$invoice, 'language' => 'en']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('html', fn (string $html): bool => str_contains($html, '750.00')));
})->with(['weekly', 'monthly']);

test('an existing draft below the minimum must be saved and reviewed before it can be issued', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $data = ['customer_id' => $customer->id, 'billing_cycle' => 'weekly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-07', 'reading_on' => '2026-09-07', 'current_reading' => '10'];
    $this->actingAs($actor)->post(route('invoices.store'), $data)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $invoice->total_minor = 7500;
    $invoice->calculation = [...$invoice->calculation, 'total_minor' => 7500];
    $invoice->save();

    $this->post(route('invoices.issue', $invoice))->assertSessionHasErrors('invoice');

    $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'draft', 'total_minor' => 7500]);
    expect(BusinessSetting::current()->next_invoice_number)->toBe(1);
    $this->put(route('invoices.update', $invoice), $data)->assertSessionHasNoErrors();
    $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'issued', 'total_minor' => 75000]);
});

test('old issued invoices keep their saved totals and replacements use the new minimum', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant, 'locale' => 'en']);
    $customer = Customer::factory()->create();
    $invoice = Invoice::factory()->for($customer)->create([
        'status' => 'issued', 'number' => 'LEGACY-001', 'issued_at' => '2026-09-30 12:00:00',
        'total_minor' => 7500,
        'calculation' => [...(new InvoiceCalculator)->calculate('0', '10', '10', '2.50', '5.00', 'none', '0'), 'total_minor' => 7500],
    ]);

    $this->actingAs($actor)->get(route('invoices.show', $invoice))->assertInertia(fn (Assert $page) => $page->where('invoice.total_minor', 7500));
    $this->post(route('invoices.replace', $invoice), ['current_reading' => '11', 'reason' => 'Correct reading'])->assertSessionHasNoErrors();

    $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'void', 'total_minor' => 7500]);
    $replacement = Invoice::query()->where('replaces_invoice_id', $invoice->id)->sole();
    expect($replacement->calculation['total_minor'])->toBe(75000);
    expect($replacement->total_minor)->toBe(75000);
});
