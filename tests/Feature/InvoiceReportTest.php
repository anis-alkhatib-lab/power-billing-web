<?php

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tariff;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('invoice report views isolate customers and use billing-period end dates in screen and CSV', function (string $type, int $expectedRows, int $issuedTotal, array $included, array $excluded) {
    $user = User::factory()->create(['locale' => 'en']);
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $tariff = Tariff::factory()->create();
    foreach ([
        ['INV-OUTSIDE', 'issued', '2026-08-01', '2026-08-07'],
        ['INV-BOUNDARY-END', 'issued', '2026-08-30', '2026-09-05'],
        ['INV-VOID', 'void', '2026-09-06', '2026-09-12'],
        [null, 'draft', '2026-09-12', '2026-09-19'],
    ] as [$number, $status, $start, $end]) {
        Invoice::factory()->for($customer)->recycle($tariff)->create(['number' => $number, 'status' => $status, 'period_start' => $start, 'period_end' => $end, 'period' => $start.'/'.$end, 'active_period' => $status === 'void' ? null : $start.'/'.$end, 'reading_on' => $end]);
    }
    Invoice::factory()->for($other)->recycle($tariff)->create(['number' => 'INV-OTHER', 'status' => 'issued', 'billing_cycle' => 'monthly', 'period_start' => '2026-09-01', 'period_end' => '2026-09-12']);
    $filters = ['type' => $type, 'customer_id' => $customer->id, 'from' => '2026-09-05', 'to' => '2026-09-12'];
    $draftNumber = 'Draft #'.Invoice::query()->where('status', 'draft')->sole()->id;
    $expectedNumbers = ['INV-BOUNDARY-END', 'INV-VOID', ...$included];
    if ($type === 'invoices_by_customer') {
        $expectedNumbers[] = $draftNumber;
    } else {
        $excluded[] = $draftNumber;
    }

    $response = $this->actingAs($user)->get(route('reports.index', $filters))->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->has('report.rows.data', $expectedRows)->where('report.totals.Invoice revenue', $issuedTotal)->where('report.totals.Outstanding invoice balance', $issuedTotal));
    $numbers = array_column($response->inertiaProps('report.rows.data'), 'number');
    expect($numbers)->toContain(...$expectedNumbers)->not->toContain(...$excluded);
    $export = $this->get(route('reports.export', $filters))->assertOk()->streamedContent();
    expect($export)->toContain(...$expectedNumbers)->not->toContain(...$excluded);
})->with([
    'customer across all dates' => ['invoices_by_customer', 4, 150000, ['INV-OUTSIDE'], ['INV-OTHER']],
    'customer in a period' => ['invoices_by_customer_period', 2, 75000, [], ['INV-OUTSIDE', 'INV-OTHER']],
    'all customers in a period' => ['invoices_by_period', 3, 150000, ['INV-OTHER'], ['INV-OUTSIDE']],
]);

test('invoice reports require their customer and date range on screen and export', function (array $filters, array $fields) {
    $this->actingAs(User::factory()->create())->get(route('reports.index', $filters))->assertSessionHasErrors($fields);
    $this->get(route('reports.export', $filters))->assertSessionHasErrors($fields);
})->with([
    'customer missing' => [['type' => 'invoices_by_customer'], ['customer_id']],
    'customer and dates missing' => [['type' => 'invoices_by_customer_period'], ['customer_id', 'from', 'to']],
    'global dates missing' => [['type' => 'invoices_by_period'], ['from', 'to']],
    'reversed range' => [['type' => 'invoices_by_period', 'from' => '2026-09-12', 'to' => '2026-09-05'], ['to']],
]);
