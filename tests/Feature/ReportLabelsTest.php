<?php

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('shared financial results use the same labels in report tables summaries and localized CSV exports', function (string $locale, string $revenue, string $allocated, string $outstanding) {
    $user = User::factory()->create(['locale' => $locale]);
    $customer = Customer::factory()->create();
    $invoice = Invoice::factory()->for($customer)->create(['status' => 'issued', 'issued_at' => '2026-09-30 12:00:00']);
    $payment = Payment::factory()->for($customer)->create(['received_on' => '2026-09-30']);
    $invoice->allocations()->create(['payment_id' => $payment->id, 'amount_minor' => 10000]);
    $this->actingAs($user);

    foreach (['invoices', 'invoices_by_customer', 'invoices_by_customer_period', 'invoices_by_period', 'unpaid', 'profit', 'top_customers'] as $type) {
        $filters = ['type' => $type, 'customer_id' => $customer->id, 'from' => '2026-09-01', 'to' => '2026-09-30'];
        $column = match ($type) {
            'profit' => 'issued_minor',
            'top_customers' => 'revenue_minor',
            default => 'payable_minor',
        };
        $response = $this->get(route('reports.index', $filters))->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('report.columns.'.$column, 'Invoice revenue')
            ->where('report.totals.Invoice revenue', 75000));
        $csv = $this->get(route('reports.export', $filters))->assertOk()->streamedContent();
        expect($csv)->toContain($revenue.',750.00');
        if (! in_array($type, ['profit', 'top_customers'], true)) {
            $response->assertInertia(fn (Assert $page) => $page
                ->where('report.columns.allocated_minor', 'Allocated invoice payments')
                ->where('report.columns.outstanding_minor', 'Outstanding invoice balance')
                ->where('report.totals.Outstanding invoice balance', 65000));
            expect($csv)->toContain($allocated, $outstanding.',650.00');
        } elseif ($type === 'profit') {
            $response->assertInertia(fn (Assert $page) => $page
                ->where('report.columns.received_minor', 'Payments received')
                ->where('report.totals.Payments received', 10000));
            expect($csv)->toContain(($locale === 'ar' ? '"الدفعات المستلمة"' : '"Payments received"').',100.00');
        }
    }
})->with([
    'English' => ['en', '"Invoice revenue"', '"Allocated invoice payments"', '"Outstanding invoice balance"'],
    'Arabic' => ['ar', '"إيرادات الفواتير"', '"دفعات الفواتير المخصصة"', '"الرصيد المستحق للفواتير"'],
]);

test('collection and statement labels distinguish receipts and running balances from allocated payments and invoice balances', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $customer = Customer::factory()->create();
    Payment::factory()->for($customer)->create();
    $this->actingAs($user);

    $this->get(route('reports.index', ['type' => 'collections']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.columns.original_amount', 'Original payment amount')
            ->where('report.columns.syp_minor', 'Payment amount (SYP)')
            ->where('report.columns.net_minor', 'Payments received')
            ->has('report.totals.Payments received')->missing('report.totals.Allocated invoice payments'));
    $this->get(route('reports.index', ['type' => 'statement', 'customer_id' => $customer->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.columns.balance_minor', 'Running balance')
            ->has('report.totals.Closing balance')
            ->missing('report.totals.Outstanding invoice balance'));
});
