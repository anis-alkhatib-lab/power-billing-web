<?php

use App\Actions\IssueInvoice;
use App\Actions\SaveInvoice;
use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Inertia\Testing\AssertableInertia as Assert;

function customerCsv(string $rows): UploadedFile
{
    return UploadedFile::fake()->createWithContent('customers.csv', "\xEF\xBB\xBFname,address,subscribed_amperes,discount,discount_type\n".$rows);
}

test('CSV transfer requires authentication and auditors cannot import either record type', function () {
    $this->get(route('csv-transfer.index'))->assertRedirect(route('login'));
    $this->get(route('csv-transfer.export', ['type' => 'customers']))->assertRedirect(route('login'));
    $this->post(route('csv-transfer.store'))->assertRedirect(route('login'));
    $auditor = User::factory()->create(['role' => UserRole::Auditor]);
    $this->actingAs($auditor);

    foreach (['customers', 'invoices'] as $type) {
        $this->post(route('csv-transfer.store'), ['type' => $type, 'csv_file' => customerCsv('A,Street,10,0,none'), 'confirm_import' => '1'])->assertForbidden();
        $this->get(route('csv-transfer.export', ['type' => $type]))->assertOk();
    }
    $this->assertDatabaseCount('customers', 0);
    $this->assertDatabaseCount('invoices', 0);
});

test('the transfer page describes the selected schemas and templates use machine column names', function (string $locale) {
    $user = User::factory()->create(['locale' => $locale]);

    $this->actingAs($user)->get(route('csv-transfer.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('csv-transfer')->has('schemas.customers.required', 5)->has('schemas.invoices.required', 4)->where('schemas.customers.required.0.name', 'name')->where('schemas.customers.required.0.description', __('csv.field.name')));
    $csv = $this->get(route('csv-transfer.template', ['type' => 'customers']))->assertOk()->streamedContent();

    expect($csv)->toBe("\xEF\xBB\xBFname,address,subscribed_amperes,discount,discount_type\n");
})->with(['ar', 'en']);

test('minimal customer CSV creates active accounts with generated unique codes and empty optional dates', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    Customer::factory()->create(['code' => 'C-000001']);

    $this->actingAs($actor)->post(route('csv-transfer.store'), ['type' => 'customers', 'csv_file' => customerCsv("\"أحمد, علي\",\"شارع\nدمشق\",12.5,0,none\nB,Street,10,5,fixed"), 'confirm_import' => '1'])->assertRedirect(route('csv-transfer.index'))->assertSessionHasNoErrors();

    $customers = Customer::query()->where('code', '!=', 'C-000001')->orderBy('id')->get();
    expect($customers->pluck('code')->all())->toBe(['C-000002', 'C-000003']);
    expect($customers[0])->toMatchArray(['name' => 'أحمد, علي', 'address' => "شارع\nدمشق", 'amperes' => '12.5', 'status' => 'active', 'opening_reading' => '0', 'category' => 'household', 'service_started_on' => null, 'opening_reading_on' => null, 'phone' => null]);
    expect($customers[1]->discount_value)->toBe('5');
    expect(BusinessSetting::current()->next_customer_number)->toBe(4);
    expect(AuditEvent::query()->where('action', 'customer.created')->count())->toBe(2);
});

test('a later invalid customer CSV record rolls back every record audit event and generated code', function (string $invalidRow) {
    $actor = User::factory()->create(['role' => UserRole::Owner, 'locale' => 'en']);

    $response = $this->actingAs($actor)->post(route('csv-transfer.store'), ['type' => 'customers', 'csv_file' => customerCsv("First,Street,10,0,none\n".$invalidRow), 'confirm_import' => '1']);

    $response->assertSessionHasErrors('csv_file');
    expect(session('errors')->first('csv_file'))->toStartWith('CSV record 3:');
    $this->assertDatabaseCount('customers', 0);
    $this->assertDatabaseCount('audit_events', 0);
    expect(BusinessSetting::current()->next_customer_number)->toBe(1);
})->with([
    'missing name' => ',Street,10,0,none',
    'zero amperes' => 'Second,Street,0,0,none',
    'negative discount' => 'Second,Street,10,-1,fixed',
    'percentage over 100' => 'Second,Street,10,101,percentage',
    'none with discount' => 'Second,Street,10,1,none',
    'invalid type' => 'Second,Street,10,1,other',
]);

test('invalid CSV headers records extensions and missing confirmation cannot import data', function (string $contents, string $name, bool $confirmed, string $field) {
    $actor = User::factory()->create(['role' => UserRole::Owner]);

    $this->actingAs($actor)->post(route('csv-transfer.store'), ['type' => 'customers', 'csv_file' => UploadedFile::fake()->createWithContent($name, $contents), 'confirm_import' => $confirmed ? '1' : '0'])->assertSessionHasErrors($field);

    $this->assertDatabaseCount('customers', 0);
})->with([
    'missing header' => ["name,address\nA,Street", 'customers.csv', true, 'csv_file'],
    'duplicate header' => ["name,address,subscribed_amperes,discount,discount_type,name\nA,Street,10,0,none,B", 'customers.csv', true, 'csv_file'],
    'unknown header' => ["name,address,subscribed_amperes,discount,discount_type,typo\nA,Street,10,0,none,B", 'customers.csv', true, 'csv_file'],
    'wrong column count' => ["name,address,subscribed_amperes,discount,discount_type\nA,Street,10", 'customers.csv', true, 'csv_file'],
    'header only' => ['name,address,subscribed_amperes,discount,discount_type', 'customers.csv', true, 'csv_file'],
    'wrong extension' => ["name,address,subscribed_amperes,discount,discount_type\nA,Street,10,0,none", 'customers.txt', true, 'csv_file'],
    'no confirmation' => ["name,address,subscribed_amperes,discount,discount_type\nA,Street,10,0,none", 'customers.csv', false, 'confirm_import'],
]);

test('customer CSV exports can be imported with fresh codes while preserving optional fields and protecting spreadsheet formulas', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $original = Customer::factory()->inactive()->create(['code' => 'OLD-CODE', 'name' => '=FORMULA()', 'address' => 'Street, Damascus', 'notes' => '0', 'opening_reading' => '10']);
    $this->actingAs($actor);
    $csv = $this->get(route('csv-transfer.export', ['type' => 'customers']))->assertOk()->streamedContent();
    expect($csv)->toContain("'=FORMULA()");

    $this->post(route('csv-transfer.store'), ['type' => 'customers', 'csv_file' => UploadedFile::fake()->createWithContent('customers.csv', $csv), 'confirm_import' => '1'])->assertSessionHasNoErrors();

    $imported = Customer::query()->whereKeyNot($original->id)->sole();
    expect($imported)->toMatchArray(['code' => 'C-000001', 'name' => '=FORMULA()', 'address' => 'Street, Damascus', 'notes' => '0', 'opening_reading' => '10', 'service_started_on' => '2026-01-01', 'status' => 'active']);
    expect($original->refresh()->status)->toBe('inactive');
});

test('minimal invoice CSV reuses tariffs calculations and customer readings and creates unnumbered drafts', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create(['code' => 'C-000001', 'opening_reading' => '10', 'discount_type' => 'percentage', 'discount_value' => '10']);
    Tariff::factory()->create();
    $csv = "customer_code,period_start,period_end,current_reading,number,status,total\nC-000001,2026-09-01,2026-09-07,20,FAKE,issued,999999";

    $this->actingAs($actor)->post(route('csv-transfer.store'), ['type' => 'invoices', 'csv_file' => UploadedFile::fake()->createWithContent('invoices.csv', $csv), 'confirm_import' => '1'])->assertSessionHasNoErrors();

    $invoice = Invoice::query()->sole();
    expect($invoice)->toMatchArray(['customer_id' => $customer->id, 'billing_cycle' => 'weekly', 'reading_on' => '2026-09-07', 'status' => 'draft', 'number' => null, 'total_minor' => 75000]);
    expect($invoice->calculation)->toMatchArray(['previous_reading' => '10.000', 'energy_minor' => 2500, 'subscription_minor' => 5000]);
    expect(BusinessSetting::current()->next_invoice_number)->toBe(1);
    $this->assertDatabaseCount('payments', 0);
    $this->assertDatabaseCount('audit_events', 1);
});

test('a later invalid invoice import rolls back drafts audit events and billing versions', function (string $row) {
    $actor = User::factory()->create(['role' => UserRole::Owner, 'locale' => 'en']);
    $customer = Customer::factory()->create(['code' => 'C-000001', 'opening_reading' => '10']);
    Tariff::factory()->create();
    $csv = "customer_code,period_start,period_end,current_reading\nC-000001,2026-09-01,2026-09-07,20\n".$row;

    $this->actingAs($actor)->post(route('csv-transfer.store'), ['type' => 'invoices', 'csv_file' => UploadedFile::fake()->createWithContent('invoices.csv', $csv), 'confirm_import' => '1'])->assertSessionHasErrors('csv_file');

    expect(session('errors')->first('csv_file'))->toStartWith('CSV record 3:');
    expect($customer->refresh()->getAttribute('billing_version'))->toBe(0);
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('audit_events', 0);
})->with([
    'unknown customer' => 'UNKNOWN,2026-09-08,2026-09-14,30',
    'decreasing reading' => 'C-000001,2026-09-08,2026-09-14,5',
    'overlap' => 'C-000001,2026-09-07,2026-09-14,30',
    'reversed dates' => 'C-000001,2026-09-14,2026-09-08,30',
    'future reading' => 'C-000001,2099-01-01,2099-01-07,30',
]);

test('invoice import respects inactive customers missing tariffs and issued invoice reading history', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->inactive()->create(['code' => 'C-000001']);
    $csv = UploadedFile::fake()->createWithContent('invoices.csv', "customer_code,period_start,period_end,current_reading\nC-000001,2026-09-01,2026-09-07,20");
    $this->actingAs($actor)->post(route('csv-transfer.store'), ['type' => 'invoices', 'csv_file' => $csv, 'confirm_import' => '1'])->assertSessionHasErrors('csv_file');
    $customer->update(['status' => 'active']);
    $this->post(route('csv-transfer.store'), ['type' => 'invoices', 'csv_file' => $csv, 'confirm_import' => '1'])->assertSessionHasErrors('csv_file');
    Tariff::factory()->create();
    $issued = app(SaveInvoice::class)->handle($actor, ['customer_id' => $customer->id, 'billing_cycle' => 'weekly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-07', 'reading_on' => '2026-09-07', 'current_reading' => '20']);
    app(IssueInvoice::class)->handle($actor, $issued);

    $this->post(route('csv-transfer.store'), ['type' => 'invoices', 'csv_file' => UploadedFile::fake()->createWithContent('invoices.csv', "customer_code,period_start,period_end,current_reading,billing_cycle,reading_on\nC-000001,2026-09-08,2026-10-07,30,monthly,2026-10-06"), 'confirm_import' => '1'])->assertSessionHasNoErrors();

    $draft = Invoice::query()->where('status', 'draft')->sole();
    expect($draft->calculation['previous_reading'])->toBe('20.000');
    expect($draft->billing_cycle)->toBe('monthly');
    expect($draft->reading_on)->toBe('2026-10-06');
    $csv = $this->get(route('csv-transfer.export', ['type' => 'invoices']))->assertOk()->streamedContent();
    expect($csv)->toContain('C-000001')->toContain('SYP')->toContain('750.00');
});

test('minimal imported customers can be billed historically and edited without inventing missing dates', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $this->actingAs($actor)->post(route('csv-transfer.store'), ['type' => 'customers', 'csv_file' => customerCsv('A,Street,10,0,none'), 'confirm_import' => '1'])->assertSessionHasNoErrors();
    $customer = Customer::query()->sole();
    Tariff::factory()->create();
    $this->get(route('invoices.create', ['customer_id' => $customer->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('invoices/form')->where('defaults.weeklyStart', now()->subDays(6)->toDateString()));
    $data = Arr::except($customer->attributesToArray(), ['id', 'code', 'billing_version', 'created_at', 'updated_at']);
    $this->put(route('customers.update', $customer), [...$data, 'phone' => '1234'])->assertSessionHasNoErrors();

    $this->post(route('csv-transfer.store'), ['type' => 'invoices', 'csv_file' => UploadedFile::fake()->createWithContent('invoices.csv', "customer_code,period_start,period_end,current_reading\n{$customer->code},2026-09-01,2026-09-07,20"), 'confirm_import' => '1'])->assertSessionHasNoErrors();
    $this->put(route('customers.update', $customer), [...$data, 'phone' => '5678'])->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $this->post(route('invoices.issue', $invoice))->assertSessionHasErrors('invoice');
    $this->put(route('invoices.update', $invoice), ['customer_id' => $customer->id, 'billing_cycle' => 'weekly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-07', 'reading_on' => '2026-09-07', 'current_reading' => '20'])->assertSessionHasNoErrors();
    $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors();

    expect($invoice->refresh()->status)->toBe('issued');
    expect($invoice->number)->not->toBeNull();

    expect($customer->refresh()->service_started_on)->toBeNull();
    expect($customer->opening_reading_on)->toBeNull();
    expect($customer->phone)->toBe('5678');
    $this->get(route('customers.show', $customer))->assertOk();
});

test('customer CSV import and export retain optional rate overrides', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    $upload = UploadedFile::fake()->createWithContent('rates.csv', "name,address,subscribed_amperes,discount,discount_type,energy_rate,ampere_rate\nA,Street,10,0,none,0,7.25\nB,Street,10,0,none,3,");
    $this->actingAs($actor)->post(route('csv-transfer.store'), ['type' => 'customers', 'csv_file' => $upload, 'confirm_import' => '1'])->assertSessionHasNoErrors();
    expect(Customer::query()->orderBy('id')->get()->map->only(['energy_rate', 'ampere_rate'])->all())->toBe([
        ['energy_rate' => '0', 'ampere_rate' => '7.25'],
        ['energy_rate' => '3', 'ampere_rate' => null],
    ]);
    $csv = $this->get(route('csv-transfer.export', ['type' => 'customers']))->assertOk()->streamedContent();
    $lines = preg_split('/\r?\n/', trim($csv));
    $header = str_getcsv(ltrim($lines[0], "\xEF\xBB\xBF"), escape: '');
    $row = array_combine($header, str_getcsv($lines[1], escape: ''));
    expect($row)->toMatchArray(['energy_rate' => '0', 'ampere_rate' => '7.25']);
});
