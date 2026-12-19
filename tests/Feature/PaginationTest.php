<?php

use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StaffExpense;
use App\Models\Tariff;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 31)->setTime(18, 0));
    $this->paginationUser = User::factory()->create(['locale' => 'en']);
    $this->paginationCustomer = Customer::factory()->create();
    Customer::factory()->count(20)->create();
    $tariff = Tariff::factory()->create();
    for ($day = 1; $day <= 21; $day++) {
        $date = sprintf('2026-10-%02d', $day);
        Invoice::factory()->for($this->paginationCustomer)->recycle($tariff)->create(['status' => 'issued', 'period_start' => $date, 'period_end' => $date, 'active_period' => $date.'/'.$date, 'issued_at' => '2026-10-31 12:00:00']);
        Payment::factory()->for($this->paginationCustomer)->create(['received_on' => '2026-10-01']);
        StaffExpense::factory()->for($this->paginationUser)->create(['spent_on' => '2026-10-01', 'paid_at' => '2026-10-01 12:00:00', 'paid_by' => $this->paginationUser->id]);
        AuditEvent::record($this->paginationUser, 'customer.updated', $this->paginationCustomer);
    }
    $this->actingAs($this->paginationUser);
});

test('all paginated tabs return ten rows with working first and last links', function (string $route, string $prop) {
    $first = $this->get(route($route))->assertOk();
    $first->assertInertia(fn (Assert $page) => $page->has($prop.'.data', 10)->where($prop.'.per_page', 10)->where($prop.'.total', 21)->where($prop.'.last_page', 3));
    $last = $this->get($first->inertiaProps($prop.'.last_page_url'))->assertOk();
    $last->assertInertia(fn (Assert $page) => $page->has($prop.'.data', 1)->where($prop.'.current_page', 3));
    $this->get($last->inertiaProps($prop.'.first_page_url'))->assertOk()->assertInertia(fn (Assert $page) => $page->has($prop.'.data', 10)->where($prop.'.current_page', 1));
})->with([
    ['customers.index', 'customers'], ['invoices.index', 'invoices'], ['payments.index', 'payments'], ['staff-expenses.index', 'expenses'],
]);

test('customer invoice and history pages keep each other selected in all pagination links', function () {
    $response = $this->get(route('customers.show', [$this->paginationCustomer, 'invoices_page' => 2, 'page' => 3]))->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->has('invoices.data', 10)->has('history.data', 1)->where('invoices.per_page', 10)->where('history.per_page', 10)->where('invoices.current_page', 2)->where('history.current_page', 3));
    expect($response->inertiaProps('invoices.first_page_url'))->toContain('invoices_page=1', 'page=3');
    expect($response->inertiaProps('history.first_page_url'))->toContain('invoices_page=2', 'page=1');
    $this->get($response->inertiaProps('invoices.last_page_url'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('invoices.current_page', 3)->where('history.current_page', 3)->has('invoices.data', 1));
});

test('every report detail table uses ten rows while full-filter totals remain constant through the last page', function (string $type) {
    $filters = ['type' => $type, 'from' => '2026-10-01', 'to' => '2026-10-31'];
    if (in_array($type, ['invoices_by_customer', 'invoices_by_customer_period', 'statement'], true)) {
        $filters['customer_id'] = $this->paginationCustomer->id;
    }
    $response = $this->get(route('reports.index', $filters))->assertOk();
    foreach ($response->inertiaProps('report.tables') as $key => $table) {
        expect($table['rows']['per_page'])->toBe(10);
        expect($table['rows']['data'])->toHaveCount(10);
        $last = $this->get($table['rows']['last_page_url'])->assertOk();
        expect($last->inertiaProps('report.totals'))->toBe($response->inertiaProps('report.totals'));
        expect($last->inertiaProps('report.tables.'.$key.'.totals'))->toBe($table['totals']);
        expect($last->inertiaProps('report.tables.'.$key.'.rows.current_page'))->toBe($table['rows']['last_page']);
        expect($last->inertiaProps('report.tables.'.$key.'.page_name'))->toBe(in_array($type, ['profit', 'weekly_profit'], true) ? $key.'_page' : 'page');
    }
})->with(['invoices', 'invoices_by_customer', 'invoices_by_customer_period', 'invoices_by_period', 'collections', 'unpaid', 'statement', 'audit', 'profit', 'weekly_profit', 'top_customers']);
