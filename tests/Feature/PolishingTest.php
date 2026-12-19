<?php

use App\Actions\InvoiceCalculator;
use App\Actions\SaveInvoice;
use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(function () {
    $path = session('csv_preview.path');
    if (is_string($path)) {
        File::delete($path);
    }
});

test('CSV preview validates all customers without saving records audit events or customer numbers', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    Customer::factory()->create(['code' => 'C-000001']);
    $rows = implode("\n", array_fill(0, 12, 'Name,Street,10,0,none'));
    $upload = UploadedFile::fake()->createWithContent('customers.csv', "name,address,subscribed_amperes,discount,discount_type\n".$rows);

    $this->actingAs($actor)->post(route('csv-transfer.preview'), ['type' => 'customers', 'csv_file' => $upload])->assertSessionHasNoErrors()->assertRedirect(route('csv-transfer.index'));

    $this->assertDatabaseCount('customers', 1);
    $this->assertDatabaseCount('audit_events', 0);
    expect(BusinessSetting::current()->next_customer_number)->toBe(1);
    expect(session('csv_preview.count'))->toBe(12);
    expect(session('csv_preview.sample'))->toHaveCount(10);
    expect(session('csv_preview.sample.0.data'))->toMatchArray(['name' => 'Name', 'category' => 'household', 'opening_reading' => '0', 'status' => 'active']);
    $this->get(route('csv-transfer.index'))->assertInertia(fn (Assert $page) => $page->has('preview.sample', 10)->missing('preview.path')->missing('preview.hash')->missing('preview.actor'));
    $token = session('csv_preview.token');
    $path = session('csv_preview.path');
    $this->post(route('csv-transfer.store'), ['type' => 'customers', 'token' => $token, 'confirm_import' => '1'])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('customers', 13);
    expect(Customer::query()->where('code', 'C-000002')->exists())->toBeTrue();
    expect(is_file($path))->toBeFalse();
    expect(session('csv_preview'))->toBeNull();
    expect(session('csv_result'))->toBe(['type' => 'customers', 'count' => 12]);
    $this->post(route('csv-transfer.store'), ['type' => 'customers', 'token' => $token, 'confirm_import' => '1'])->assertSessionHasErrors('token');
    $this->assertDatabaseCount('customers', 13);
});

test('CSV preview collects errors across the file and cannot confirm an invalid preview', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $csv = "name,address,subscribed_amperes,discount,discount_type\nValid,Street,10,0,none\nInvalid,Street,0,0,none\nSecond,Street,10,101,percentage";

    $this->actingAs($actor)->post(route('csv-transfer.preview'), ['type' => 'customers', 'csv_file' => UploadedFile::fake()->createWithContent('customers.csv', $csv)])->assertSessionHasNoErrors();

    expect(session('csv_preview.errorCount'))->toBe(2);
    expect(session('csv_preview.errors'))->toHaveCount(2);
    expect(session('csv_preview.path'))->toBeNull();
    $this->assertDatabaseCount('customers', 0);
    $this->assertDatabaseCount('audit_events', 0);
    $this->post(route('csv-transfer.store'), ['type' => 'customers', 'token' => session('csv_preview.token'), 'confirm_import' => '1'])->assertSessionHasErrors('token');
});

test('CSV confirmation rejects changed expired mismatched and unauthorized previews', function (string $change) {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $csv = "name,address,subscribed_amperes,discount,discount_type\nValid,Street,10,0,none";
    $this->actingAs($actor)->post(route('csv-transfer.preview'), ['type' => 'customers', 'csv_file' => UploadedFile::fake()->createWithContent('customers.csv', $csv)])->assertSessionHasNoErrors();
    $staged = session('csv_preview');
    $payload = ['type' => 'customers', 'token' => $staged['token'], 'confirm_import' => '1'];
    if ($change === 'expired') {
        $this->travel(16)->minutes();
    } elseif ($change === 'file') {
        File::append($staged['path'], "\nChanged,Street,10,0,none");
    } elseif ($change === 'token') {
        $payload['token'] = (string) Str::uuid();
    } elseif ($change === 'type') {
        $payload['type'] = 'invoices';
    } elseif ($change === 'actor') {
        $this->actingAs(User::factory()->create(['role' => UserRole::Accountant]));
    } else {
        $payload['confirm_import'] = '0';
    }

    $this->post(route('csv-transfer.store'), $payload)->assertSessionHasErrors($change === 'confirmation' ? 'confirm_import' : 'token');

    $this->assertDatabaseCount('customers', 0);
    $this->assertDatabaseCount('audit_events', 0);
})->with(['expired', 'file', 'token', 'type', 'actor', 'confirmation']);

test('invoice previews calculate totals without leaving drafts and confirmation rechecks overlapping periods', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create(['code' => 'C-000001', 'opening_reading' => '10']);
    Tariff::factory()->create();
    $csv = "customer_code,period_start,period_end,current_reading\nC-000001,2026-09-01,2026-09-07,20";

    $this->actingAs($actor)->post(route('csv-transfer.preview'), ['type' => 'invoices', 'csv_file' => UploadedFile::fake()->createWithContent('invoices.csv', $csv)])->assertSessionHasNoErrors();

    expect(session('csv_preview.sample.0.data.total_minor'))->toBe(75000);
    expect(session('csv_preview.sample.0.data.billing_cycle'))->toBe('weekly');
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('audit_events', 0);
    expect($customer->refresh()->billing_version)->toBe(0);
    app(SaveInvoice::class)->handle($actor, ['customer_id' => $customer->id, 'billing_cycle' => 'weekly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-07', 'reading_on' => '2026-09-07', 'current_reading' => '20']);
    $this->post(route('csv-transfer.store'), ['type' => 'invoices', 'token' => session('csv_preview.token'), 'confirm_import' => '1'])->assertSessionHasErrors('csv_file');
    $this->assertDatabaseCount('invoices', 1);
    $this->assertDatabaseCount('audit_events', 1);
});

test('guests and auditors cannot create CSV previews', function () {
    $this->post(route('csv-transfer.preview'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['role' => UserRole::Auditor]))->post(route('csv-transfer.preview'))->assertForbidden();
});

test('creating a preview removes only expired CSV staging files', function () {
    $directory = storage_path('app/private');
    File::ensureDirectoryExists($directory);
    $expired = $directory.'/csv-import-'.Str::uuid().'.csv';
    $current = $directory.'/csv-import-'.Str::uuid().'.csv';
    $unrelated = $directory.'/customer-export-'.Str::uuid().'.csv';
    foreach ([$expired, $current, $unrelated] as $path) {
        File::put($path, 'example');
    }
    touch($expired, now()->subMinutes(16)->timestamp);
    touch($unrelated, now()->subDays(30)->timestamp);

    try {
        $csv = "name,address,subscribed_amperes,discount,discount_type\nName,Street,10,0,none";
        $this->actingAs(User::factory()->create(['role' => UserRole::Owner]))->post(route('csv-transfer.preview'), ['type' => 'customers', 'csv_file' => UploadedFile::fake()->createWithContent('customers.csv', $csv)])->assertSessionHasNoErrors();
        expect(is_file($expired))->toBeFalse();
        expect(is_file($current))->toBeTrue();
        expect(is_file($unrelated))->toBeTrue();
    } finally {
        File::delete([$expired, $current, $unrelated]);
    }
});

test('about shows the version without exposing filesystem paths', function () {
    $this->get(route('about'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['role' => UserRole::Auditor]))->get(route('about'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('about')->where('version', config('billing.version'))->missing('databasePath')->missing('backupPath'));
    $this->post('/settings/backups/open-folder')->assertNotFound();
});

test('the Owner backup reminder distinguishes missing current and overdue successful backups', function () {
    $this->freezeTime();
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $this->actingAs($actor)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('backupStatus.lastCreatedAt', null)->where('backupStatus.overdue', true));
    AuditEvent::record($actor, 'backup.created', $actor);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('backupStatus.overdue', false)->has('backupStatus.lastCreatedAt'));
    $this->travel(8)->days();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('backupStatus.overdue', true));
    $this->actingAs(User::factory()->create(['role' => UserRole::Accountant]))->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('backupStatus', null));
});

test('invoice and payment customer choices include phone numbers for lookup', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    Customer::factory()->create(['phone' => '0991234567']);
    $this->actingAs($actor)->get(route('invoices.create'))->assertInertia(fn (Assert $page) => $page->where('customers.0.phone', '0991234567'));
    $this->get(route('payments.create'))->assertInertia(fn (Assert $page) => $page->where('customers.0.phone', '0991234567'));
});

test('replacement review uses saved financial terms without changing the invoice or numbering', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create(['amperes' => '99', 'discount_type' => 'percentage', 'discount_value' => '50']);
    $tariff = Tariff::factory()->create(['energy_rate' => '99', 'ampere_rate' => '99']);
    $calculation = app(InvoiceCalculator::class)->calculate('10', '20', '10', '25.00', '50.00', 'percentage', '10');
    $invoice = Invoice::factory()->create(['customer_id' => $customer->id, 'tariff_id' => $tariff->id, 'status' => 'issued', 'number' => 'INV-000001', 'issued_at' => now(), 'calculation' => $calculation, 'total_minor' => $calculation['total_minor']]);
    $before = $invoice->refresh()->getAttributes();

    $this->actingAs($actor)->postJson(route('invoices.replace.preview', $invoice), ['current_reading' => '30', 'reason' => 'Correct meter reading'])->assertOk()->assertExactJson(['total_minor' => 90000]);

    expect($invoice->refresh()->getAttributes())->toBe($before);
    expect(BusinessSetting::current()->next_invoice_number)->toBe(1);
    $this->assertDatabaseCount('invoices', 1);
    $this->assertDatabaseCount('audit_events', 0);
    $this->postJson(route('invoices.replace.preview', $invoice), ['current_reading' => '9', 'reason' => 'Correction'])->assertUnprocessable()->assertJsonValidationErrors('current_reading');
    $this->postJson(route('invoices.replace.preview', $invoice), ['current_reading' => 'wrong', 'reason' => 'Correction'])->assertUnprocessable()->assertJsonValidationErrors('current_reading');
    $this->postJson(route('invoices.replace.preview', $invoice), ['current_reading' => '30'])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->actingAs(User::factory()->create(['role' => UserRole::Auditor]))->postJson(route('invoices.replace.preview', $invoice), ['current_reading' => '30', 'reason' => 'Correction'])->assertForbidden();
    expect($invoice->refresh()->getAttributes())->toBe($before);
});
