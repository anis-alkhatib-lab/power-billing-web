<?php

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tariff;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('invoice lists and reports separate all matching statuses across pagination and exclude dates outside the filter', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $tariff = Tariff::factory()->create();
    Invoice::factory()->count(51)->recycle($tariff)->create(['status' => 'issued', 'total_minor' => 150000, 'issued_at' => '2026-09-30 12:00:00']);
    Invoice::factory()->recycle($tariff)->create(['status' => 'void', 'total_minor' => 900000, 'active_period' => null]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'draft', 'total_minor' => 800000]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'total_minor' => 999999, 'reading_on' => '2026-09-29', 'period_end' => '2026-09-29']);
    $filters = ['from' => '2026-09-30', 'to' => '2026-09-30', 'page' => 2];
    $summary = ['issued' => ['count' => 51, 'total_minor' => 7650000], 'void' => ['count' => 1, 'total_minor' => 900000], 'draft' => ['count' => 1, 'total_minor' => 800000]];

    $this->actingAs($user)->get(route('invoices.index', $filters))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('invoiceSummary', $summary)->has('invoices.data', 10)->where('invoices.total', 53));
    $this->get(route('reports.index', $filters))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('report.invoiceSummary', $summary)->has('report.rows.data', 10)->where('report.rows.total', 53)
        ->where('report.totals.Invoice revenue', 7650000)->where('report.totals.Outstanding invoice balance', 7650000));
    $export = $this->get(route('reports.export', $filters))->assertOk()->streamedContent();

    expect($export)->toContain('Issued,51,76500.00', 'Cancelled,1,9000.00', 'Draft,1,8000.00', '"Invoice revenue",76500.00', '"Outstanding invoice balance",76500.00', 'Draft and cancelled amounts are shown separately');
});

test('status filters keep list report and CSV totals consistent', function (string $status, int $issuedTotal) {
    $user = User::factory()->create(['locale' => 'en']);
    $tariff = Tariff::factory()->create();
    foreach (['issued', 'void', 'draft'] as $invoiceStatus) {
        Invoice::factory()->recycle($tariff)->create(['status' => $invoiceStatus, 'total_minor' => 150000]);
    }

    $this->actingAs($user)->get(route('invoices.index', ['status' => $status]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('invoices.data', 1)->where('invoices.data.0.status', $status)->where('invoiceSummary.'.$status.'.count', 1));
    $this->get(route('reports.index', ['status' => $status]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('report.rows.data', 1)->where('report.rows.data.0.invoice_status', $status)
        ->where('report.rows.data.0.payable_minor', $issuedTotal)->where('report.rows.data.0.outstanding_minor', $issuedTotal)
        ->where('report.totals.Invoice revenue', $issuedTotal)->where('report.totals.Outstanding invoice balance', $issuedTotal));
    $export = $this->get(route('reports.export', ['status' => $status]))->assertOk()->streamedContent();

    expect($export)->toContain('"Invoice revenue",'.($issuedTotal === 0 ? '0.00' : '1500.00'));
})->with(['issued' => ['issued', 150000], 'cancelled' => ['void', 0], 'draft' => ['draft', 0]]);

test('dashboard and invoice reports use the same billing end dates regardless of reading or issue dates', function () {
    $user = User::factory()->create();
    $tariff = Tariff::factory()->create();
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'total_minor' => 75000, 'reading_on' => '2026-09-30', 'issued_at' => '2026-09-29 12:00:00']);
    Invoice::factory()->recycle($tariff)->create(['status' => 'void', 'total_minor' => 900000, 'reading_on' => '2026-09-30', 'issued_at' => '2026-09-30 12:00:00']);
    Invoice::factory()->recycle($tariff)->create(['status' => 'draft', 'total_minor' => 800000, 'reading_on' => '2026-09-30']);
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'total_minor' => 50000, 'reading_on' => '2026-09-29', 'issued_at' => '2026-09-30 12:00:00']);

    $this->actingAs($user)->get(route('dashboard', ['from' => '2026-09-30', 'to' => '2026-09-30', 'status' => 'draft']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('invoiceSummary', ['issued' => ['count' => 2, 'total_minor' => 125000], 'void' => ['count' => 1, 'total_minor' => 900000], 'draft' => ['count' => 1, 'total_minor' => 800000]])
        ->where('stats.issuedMinor', 125000)->where('stats.outstandingMinor', 125000)->where('stats.overallProfitMinor', 125000)
        ->where('chartPeriods.daily.0.issued_minor', 125000)->has('topCustomers', 2)->missing('filters.status'));
});

test('empty lists and reports show zero for every status', function () {
    $summary = ['issued' => ['count' => 0, 'total_minor' => 0], 'void' => ['count' => 0, 'total_minor' => 0], 'draft' => ['count' => 0, 'total_minor' => 0]];

    $this->actingAs(User::factory()->create())->get(route('invoices.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('invoiceSummary', $summary));
    $this->get(route('reports.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('report.invoiceSummary', $summary));
});

test('unpaid reports exclude draft cancelled and fully paid invoices', function () {
    $tariff = Tariff::factory()->create();
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'total_minor' => 75000]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'void', 'total_minor' => 900000]);
    Invoice::factory()->recycle($tariff)->create(['status' => 'draft', 'total_minor' => 800000]);
    $paid = Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'total_minor' => 75000]);
    $payment = Payment::factory()->for($paid->customer)->create(['amount_minor' => 75000, 'syp_minor' => 75000]);
    $paid->allocations()->create(['payment_id' => $payment->id, 'amount_minor' => 75000]);

    $this->actingAs(User::factory()->create())->get(route('reports.index', ['type' => 'unpaid', 'status' => 'draft']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('report.rows.data', 1)->where('report.rows.data.0.invoice_status', 'issued')
        ->where('report.invoiceSummary', ['issued' => ['count' => 1, 'total_minor' => 75000], 'void' => ['count' => 0, 'total_minor' => 0], 'draft' => ['count' => 0, 'total_minor' => 0]])
        ->where('report.totals.Outstanding invoice balance', 75000)->where('report.notes.0', 'invoiceScope.Unpaid')->missing('filters.status'));
});

test('reports reject unknown invoice status on screen and CSV', function () {
    $this->actingAs(User::factory()->create())->get(route('reports.index', ['status' => 'unknown']))->assertSessionHasErrors('status');
    $this->get(route('reports.export', ['status' => 'unknown']))->assertSessionHasErrors('status');
});
