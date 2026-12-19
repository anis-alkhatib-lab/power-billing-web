<?php

use App\Actions\IssueInvoice;
use App\Actions\SaveInvoice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

function weeklyInvoiceData(Customer $customer, array $changes = []): array
{
    return ['customer_id' => $customer->id, 'billing_cycle' => 'weekly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-07', 'reading_on' => '2026-09-07', 'current_reading' => '10', ...$changes];
}

test('consecutive weekly invoices in one month keep the reading chain and charge subscription per cycle', function () {
    $user = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $first = app(IssueInvoice::class)->handle($user, app(SaveInvoice::class)->handle($user, weeklyInvoiceData($customer)));

    $this->actingAs($user)->post(route('invoices.store'), weeklyInvoiceData($customer, ['period_start' => '2026-09-08', 'period_end' => '2026-09-14', 'reading_on' => '2026-09-14', 'current_reading' => '20']))->assertSessionHasNoErrors();
    $second = Invoice::query()->where('status', 'draft')->sole();
    $this->post(route('invoices.issue', $second))->assertSessionHasNoErrors();

    expect($second->refresh()->calculation)->toMatchArray(['previous_reading' => '10.000', 'consumption' => '10.000', 'subscription_minor' => 5000, 'total_minor' => 75000]);
    expect($first->calculation['subscription_minor'])->toBe(5000);
    expect($second->number)->toBe('INV-000002');
    expect($second->period)->toBe('2026-09-08/2026-09-14');
});

test('a weekly customer can switch to a monthly date range by editing a draft', function () {
    $user = User::factory()->create(['role' => UserRole::Accountant, 'locale' => 'en']);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    app(IssueInvoice::class)->handle($user, app(SaveInvoice::class)->handle($user, weeklyInvoiceData($customer)));
    $draft = app(SaveInvoice::class)->handle($user, weeklyInvoiceData($customer, ['period_start' => '2026-09-08', 'period_end' => '2026-09-14', 'reading_on' => '2026-09-14', 'current_reading' => '20']));

    $this->actingAs($user)->put(route('invoices.update', $draft), weeklyInvoiceData($customer, ['billing_cycle' => 'monthly', 'period_start' => '2026-09-08', 'period_end' => '2026-10-07', 'reading_on' => '2026-10-07', 'current_reading' => '40']))->assertSessionHasNoErrors();
    $this->post(route('invoices.issue', $draft))->assertSessionHasNoErrors();

    expect($draft->refresh())->toMatchArray(['status' => 'issued', 'billing_cycle' => 'monthly', 'period_start' => '2026-09-08', 'period_end' => '2026-10-07', 'total_minor' => 75000]);
    expect($draft->calculation)->toMatchArray(['previous_reading' => '10.000', 'subscription_minor' => 5000]);
    $export = $this->get(route('reports.export', ['type' => 'invoices']))->assertOk();
    expect($export->streamedContent())->toContain('Monthly,2026-09-08,2026-10-07');
    $this->assertDatabaseCount('invoices', 2);
});

test('weekly and monthly invoices cannot overlap active dates', function (array $changes) {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    app(SaveInvoice::class)->handle($user, weeklyInvoiceData($customer));

    $this->actingAs($user)->post(route('invoices.store'), weeklyInvoiceData($customer, $changes))->assertSessionHasErrors('period_start');

    $this->assertDatabaseCount('invoices', 1);
})->with([
    'duplicate week' => [[]],
    'boundary overlap' => [['period_start' => '2026-09-07', 'period_end' => '2026-09-13', 'reading_on' => '2026-09-13']],
    'monthly containing week' => [['billing_cycle' => 'monthly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'reading_on' => '2026-09-30']],
]);

test('invalid ranges cycles and reading dates cannot create financial records', function (array $changes, string $field) {
    $user = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();

    $this->actingAs($user)->post(route('invoices.store'), weeklyInvoiceData($customer, $changes))->assertSessionHasErrors($field);

    $this->assertDatabaseCount('invoices', 0);
})->with([
    'end before start' => [['period_end' => '2026-08-31'], 'period_end'],
    'reading before period' => [['reading_on' => '2026-08-31'], 'reading_on'],
    'reading after period' => [['reading_on' => '2026-09-08'], 'reading_on'],
    'unsupported cycle' => [['billing_cycle' => 'daily'], 'billing_cycle'],
    'before opening reading' => [['period_start' => '2025-12-25', 'period_end' => '2025-12-31', 'reading_on' => '2025-12-31'], 'period_start'],
]);

test('weekly tariffs use the period start date and replacement preserves the dates and cycle', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    Tariff::factory()->create(['effective_on' => '2026-09-08', 'energy_rate' => '3.00']);
    $first = app(IssueInvoice::class)->handle($user, app(SaveInvoice::class)->handle($user, weeklyInvoiceData($customer)));
    $second = app(IssueInvoice::class)->handle($user, app(SaveInvoice::class)->handle($user, weeklyInvoiceData($customer, ['period_start' => '2026-09-08', 'period_end' => '2026-09-14', 'reading_on' => '2026-09-14', 'current_reading' => '20'])));

    $this->actingAs($user)->post(route('invoices.replace', $second), ['current_reading' => '21', 'reason' => 'Correct meter transcription'])->assertSessionHasNoErrors();

    $replacement = Invoice::query()->where('replaces_invoice_id', $second->id)->sole();
    expect($first->calculation['energy_rate'])->toBe('2.50');
    expect($replacement)->toMatchArray(['billing_cycle' => 'weekly', 'period_start' => '2026-09-08', 'period_end' => '2026-09-14']);
    expect($replacement->calculation['energy_rate'])->toBe('3.00');
    expect($second->refresh()->status)->toBe('void');
});

test('weekly defaults respect the latest issued period and invoice filters select a cycle', function () {
    $this->travelTo(now()->setDate(2026, 9, 10)->startOfDay());
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $invoice = app(IssueInvoice::class)->handle($user, app(SaveInvoice::class)->handle($user, weeklyInvoiceData($customer)));

    $this->actingAs($user)->get(route('invoices.create', ['customer_id' => $customer->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('defaults.weeklyStart', '2026-09-08')->where('defaults.end', '2026-09-10'));
    $this->get(route('invoices.index', ['billing_cycle' => 'weekly']))->assertOk()->assertInertia(fn (Assert $page) => $page->has('invoices.data', 1)->where('invoices.data.0.id', $invoice->id));
    $this->get(route('invoices.index', ['billing_cycle' => 'monthly']))->assertOk()->assertInertia(fn (Assert $page) => $page->has('invoices.data', 0));
});

test('upgrading legacy monthly invoices preserves issued financial fields and adds their date range', function () {
    $invoice = Invoice::factory()->create(['status' => 'issued', 'number' => 'INV-LEGACY']);
    DB::table('invoices')->where('id', $invoice->id)->update(['period' => '2026-09', 'active_period' => '2026-09']);
    Schema::table('invoices', function (Blueprint $table): void {
        $table->dropIndex(['customer_id', 'status', 'period_start', 'period_end']);
        $table->dropColumn(['billing_cycle', 'period_start', 'period_end']);
    });
    $original = (array) DB::table('invoices')->where('id', $invoice->id)->first();

    $migration = require database_path('migrations/2026_10_11_124045_add_billing_date_ranges_to_invoices_table.php');
    $migration->up();

    $upgraded = (array) DB::table('invoices')->where('id', $invoice->id)->first();
    expect($upgraded)->toMatchArray($original);
    expect($upgraded)->toMatchArray(['billing_cycle' => 'monthly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-30']);
});
