<?php

use App\Actions\AllocateCredit;
use App\Actions\BuildReport;
use App\Actions\CancelInvoice;
use App\Actions\IssueInvoice;
use App\Actions\RecordPayment;
use App\Actions\SaveInvoice;
use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use App\Repositories\BillingRepository;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function cancellationDraft(User $actor, Customer $customer, array $changes = []): Invoice
{
    return app(SaveInvoice::class)->handle($actor, ['customer_id' => $customer->id, 'billing_cycle' => 'weekly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-07', 'reading_on' => '2026-09-07', 'current_reading' => '10', ...$changes]);
}

test('cancelling an unpaid issued invoice updates lists dashboard reports and CSV immediately and retains its history', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant, 'locale' => 'en']);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $invoice = app(IssueInvoice::class)->handle($actor, cancellationDraft($actor, $customer));
    $saved = $invoice->refresh()->only(['number', 'calculation', 'customer_snapshot', 'company_snapshot', 'total_minor', 'issued_at', 'due_on']);
    $nextNumber = BusinessSetting::current()->next_invoice_number;
    $this->actingAs($actor)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.issuedMinor', 75000)->where('stats.outstandingMinor', 75000));
    $this->get(route('invoices.index'))->assertInertia(fn (Assert $page) => $page->where('invoices.data.0.status', 'issued'));

    $this->post(route('invoices.cancel', $invoice), ['reason' => 'Billing was not required'])->assertSessionHasNoErrors()->assertRedirect(route('invoices.show', $invoice));

    expect($invoice->refresh()->status)->toBe('void');
    expect($invoice->active_period)->toBeNull();
    expect($invoice->void_reason)->toBe('Billing was not required');
    expect($invoice->only(array_keys($saved)))->toBe($saved);
    expect(BusinessSetting::current()->next_invoice_number)->toBe($nextNumber);
    expect(app(BillingRepository::class)->balance($customer->id))->toBe(0);
    $this->assertDatabaseCount('invoices', 1);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.issuedMinor', 0)->where('stats.outstandingMinor', 0)->where('stats.creditMinor', 0));
    $this->get(route('invoices.index'))->assertInertia(fn (Assert $page) => $page->where('invoices.data.0.status', 'void'));
    $this->get(route('receipts.show', [$invoice, 'language' => 'en']))->assertInertia(fn (Assert $page) => $page->where('html', fn (string $html): bool => str_contains($html, 'CANCELLED — not payable')));
    $this->get(route('customers.show', $customer))->assertInertia(fn (Assert $page) => $page->where('balanceMinor', 0)->where('invoices.data.0.status', 'void'));
    foreach (['invoices', 'invoices_by_customer', 'invoices_by_customer_period', 'invoices_by_period'] as $type) {
        $this->get(route('reports.index', ['type' => $type, 'customer_id' => $customer->id, 'from' => '2026-09-01', 'to' => '2026-09-07']))->assertInertia(fn (Assert $page) => $page->where('report.totals.Invoice revenue', 0)->where('report.rows.data.0.status', 'Cancelled')->where('report.rows.data.0.outstanding_minor', 0)->where('report.rows.data.0.allocated_minor', 0));
    }
    expect(app(BuildReport::class)->handle(['type' => 'unpaid'])['rows'])->toBe([]);
    $statement = app(BuildReport::class)->handle(['type' => 'statement', 'customer_id' => $customer->id]);
    expect($statement['totals']['Closing balance'])->toBe(0);
    expect(array_sum(array_column($statement['rows'], 'credit_minor')))->toBe(75000);
    expect(AuditEvent::query()->where('action', 'invoice.cancelled')->sole()->reason)->toBe('Billing was not required');
    expect($this->get(route('reports.export', ['type' => 'invoices']))->assertOk()->streamedContent())->toContain('Cancelled', '"Outstanding invoice balance",0.00');
});

test('cancelling a paid invoice releases credit without removing the receipt or historical allocations', function (string $currency) {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $invoice = app(IssueInvoice::class)->handle($actor, cancellationDraft($actor, $customer));
    $payment = app(RecordPayment::class)->handle($actor, ['customer_id' => $customer->id, 'currency' => $currency, 'amount' => $currency === 'USD' ? '1' : '1000', 'exchange_rate' => $currency === 'USD' ? '1000' : null, 'received_on' => '2026-09-07', 'notes' => null, 'request_key' => (string) Str::uuid()]);
    $receipt = $payment->refresh()->getAttributes();
    $allocation = PaymentAllocation::query()->sole()->getAttributes();

    $this->actingAs($actor)->post(route('invoices.cancel', $invoice), ['reason' => 'Cancelled service'])->assertSessionHasNoErrors();

    expect($payment->refresh()->getAttributes())->toBe($receipt);
    expect(PaymentAllocation::query()->sole()->getAttributes())->toBe($allocation);
    expect($payment->reversal)->toBeNull();
    expect(app(BillingRepository::class)->allocated($invoice->id))->toBe(0);
    expect(app(BillingRepository::class)->balance($customer->id))->toBe(-100000);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.issuedMinor', 0)->where('stats.receivedMinor', 100000)->where('stats.outstandingMinor', 0)->where('stats.creditMinor', 100000));
    $this->get(route('payments.show', $payment))->assertInertia(fn (Assert $page) => $page->where('availableCreditMinor', 100000)->where('payment.allocations.0.invoice.status', 'void'));
    $newInvoice = app(IssueInvoice::class)->handle($actor, cancellationDraft($actor, $customer));
    expect(app(BillingRepository::class)->allocated($newInvoice->id))->toBe(75000);
    $this->assertDatabaseCount('payment_allocations', 2);
    $this->get(route('payments.show', $payment))->assertInertia(fn (Assert $page) => $page->where('availableCreditMinor', 25000));
})->with(['SYP', 'USD']);

test('payment reversal can use credit released by a cancelled invoice to cover other invoices immediately', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $first = app(IssueInvoice::class)->handle($actor, cancellationDraft($actor, $customer));
    $last = app(IssueInvoice::class)->handle($actor, cancellationDraft($actor, $customer, ['period_start' => '2026-09-08', 'period_end' => '2026-09-14', 'reading_on' => '2026-09-14', 'current_reading' => '20']));
    $receipts = [];
    foreach (['500', '1000'] as $amount) {
        $receipts[] = app(RecordPayment::class)->handle($actor, ['customer_id' => $customer->id, 'currency' => 'SYP', 'amount' => $amount, 'exchange_rate' => null, 'received_on' => '2026-09-14', 'notes' => null, 'request_key' => (string) Str::uuid()]);
    }
    $this->actingAs($actor)->post(route('invoices.cancel', $last), ['reason' => 'Service cancelled'])->assertSessionHasNoErrors();
    $this->post(route('payments.reverse', $receipts[0]), ['reason' => 'Wrong receipt'])->assertSessionHasNoErrors();

    expect(app(BillingRepository::class)->allocated($first->id))->toBe(75000);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.issuedMinor', 75000)->where('stats.receivedMinor', 100000)->where('stats.outstandingMinor', 0)->where('stats.creditMinor', 25000));
    $this->get(route('payments.index'))->assertInertia(fn (Assert $page) => $page->has('payments.data.1.reversal'));
    $this->get(route('invoices.show', $first))->assertInertia(fn (Assert $page) => $page->where('allocatedMinor', 75000));
    $this->get(route('reports.index', ['type' => 'collections']))->assertInertia(fn (Assert $page) => $page->where('report.totals.Payments received', 100000));
});

test('cancelling a draft frees its billing period and changes no accounting or invoice numbers', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $draft = cancellationDraft($actor, $customer);
    $this->actingAs($actor)->post(route('invoices.cancel', $draft), ['reason' => 'Duplicate request'])->assertSessionHasNoErrors();

    expect($draft->refresh()->issued_at)->toBeNull();
    expect($draft->number)->toBeNull();
    $this->get(route('receipts.show', $draft))->assertNotFound();
    $this->post(route('receipts.store', $draft))->assertNotFound();
    expect(BusinessSetting::current()->next_invoice_number)->toBe(1);
    expect(app(BuildReport::class)->handle(['type' => 'statement', 'customer_id' => $customer->id])['rows'])->toBe([]);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.drafts', 0)->where('stats.issuedMinor', 0));
    expect(cancellationDraft($actor, $customer)->status)->toBe('draft');
});

test('older issued invoices cannot be cancelled and later drafts require fresh review after cancellation', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $first = app(IssueInvoice::class)->handle($actor, cancellationDraft($actor, $customer));
    $last = app(IssueInvoice::class)->handle($actor, cancellationDraft($actor, $customer, ['period_start' => '2026-09-08', 'period_end' => '2026-09-14', 'reading_on' => '2026-09-14', 'current_reading' => '20']));
    $later = cancellationDraft($actor, $customer, ['period_start' => '2026-09-15', 'period_end' => '2026-09-21', 'reading_on' => '2026-09-21', 'current_reading' => '30']);
    $this->actingAs($actor)->post(route('invoices.cancel', $first), ['reason' => 'Older invoice'])->assertSessionHasErrors('invoice');
    expect($first->refresh()->status)->toBe('issued');
    $this->post(route('invoices.cancel', $last), ['reason' => 'Latest invoice'])->assertSessionHasNoErrors();
    $this->post(route('invoices.issue', $later))->assertSessionHasErrors('invoice');
    expect($later->refresh()->status)->toBe('draft');
    $reviewed = cancellationDraft($actor, $customer, ['period_start' => '2026-09-08', 'period_end' => '2026-09-14', 'reading_on' => '2026-09-14', 'current_reading' => '20']);
    expect($reviewed->calculation['previous_reading'])->toBe('10.000');
});

test('cancellation rejects guests auditors invalid reasons and stale duplicate requests without financial changes', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $invoice = app(IssueInvoice::class)->handle($actor, cancellationDraft($actor, $customer));
    $this->post(route('invoices.cancel', $invoice))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['role' => UserRole::Auditor]))->post(route('invoices.cancel', $invoice), ['reason' => 'Cancellation'])->assertForbidden();
    foreach (['', str_repeat('x', 2001), ['invalid']] as $reason) {
        $this->actingAs($actor)->post(route('invoices.cancel', $invoice), ['reason' => $reason])->assertSessionHasErrors('reason');
    }
    expect($invoice->refresh()->status)->toBe('issued');
    $this->post(route('invoices.cancel', $invoice), ['reason' => 'Valid reason'])->assertSessionHasNoErrors();
    $this->post(route('invoices.cancel', $invoice), ['reason' => 'Retry'])->assertForbidden();
    expect(fn () => app(CancelInvoice::class)->handle($actor, $invoice, 'Stale request'))->toThrow(ValidationException::class);
    expect(AuditEvent::query()->where('action', 'invoice.cancelled')->count())->toBe(1);
});

test('cancellation rolls back invoice allocations numbering and audit if credit redistribution fails', function () {
    $actor = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    Tariff::factory()->create();
    $invoice = app(IssueInvoice::class)->handle($actor, cancellationDraft($actor, $customer));
    $saved = $invoice->refresh()->getAttributes();
    $events = AuditEvent::query()->count();
    $version = $customer->refresh()->billing_version;
    $number = BusinessSetting::current()->next_invoice_number;
    $this->mock(AllocateCredit::class)->shouldReceive('handle')->once()->andThrow(new RuntimeException('Allocation failure'));

    $this->withoutExceptionHandling();
    expect(fn () => $this->actingAs($actor)->post(route('invoices.cancel', $invoice), ['reason' => 'Cancellation']))->toThrow(RuntimeException::class);

    expect($invoice->refresh()->getAttributes())->toBe($saved);
    expect($customer->refresh()->billing_version)->toBe($version);
    expect(BusinessSetting::current()->next_invoice_number)->toBe($number);
    $this->assertDatabaseCount('audit_events', $events);
});

test('invoice cancellation permissions cover every role and invoice status', function (UserRole $role, string $status, bool $allowed) {
    $actor = User::factory()->create(['role' => $role]);
    expect($actor->can('cancel', Invoice::factory()->make(['status' => $status])))->toBe($allowed);
})->with([
    [UserRole::Owner, 'draft', true], [UserRole::Owner, 'issued', true], [UserRole::Owner, 'void', false],
    [UserRole::Accountant, 'draft', true], [UserRole::Accountant, 'issued', true], [UserRole::Accountant, 'void', false],
    [UserRole::Auditor, 'draft', false], [UserRole::Auditor, 'issued', false], [UserRole::Auditor, 'void', false],
]);
