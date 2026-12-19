<?php

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tariff;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('invoice filters combine customer cycle status and inclusive end dates and persist through pagination', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $tariff = Tariff::factory()->create();
    for ($day = 1; $day <= 21; $day++) {
        $date = sprintf('2026-10-%02d', $day);
        Invoice::factory()->for($customer)->recycle($tariff)->create(['billing_cycle' => 'weekly', 'status' => 'issued', 'period_start' => $date, 'period_end' => $date, 'active_period' => $date.'/'.$date]);
    }
    foreach ([['customer_id' => $other->id], ['billing_cycle' => 'monthly'], ['status' => 'draft'], ['status' => 'void', 'active_period' => null], ['period_end' => '2026-10-22']] as $changes) {
        Invoice::factory()->for($customer)->recycle($tariff)->create(['billing_cycle' => 'weekly', 'status' => 'issued', 'period_start' => '2026-10-01', 'period_end' => '2026-10-21', 'active_period' => (string) Str::uuid(), ...$changes]);
    }
    $filters = ['customer_id' => (string) $customer->id, 'billing_cycle' => 'weekly', 'status' => 'issued', 'from' => '2026-10-01', 'to' => '2026-10-21'];
    $first = $this->actingAs($user)->get(route('invoices.index', $filters))->assertOk();
    $first->assertInertia(fn (Assert $page) => $page->where('filters', $filters)->where('invoices.total', 21)->has('invoices.data', 10)->where('invoiceSummary.issued.count', 21)->where('invoiceSummary.draft.count', 0)->where('invoiceSummary.void.count', 0));
    $this->get($first->inertiaProps('invoices.next_page_url'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters', $filters)->where('invoices.current_page', 2)->where('invoices.total', 21)->has('invoices.data', 10));
    $this->get(route('invoices.index', [...$filters, 'status' => 'draft']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('invoices.current_page', 1)->where('invoices.total', 1)->where('filters.status', 'draft'));
});

test('All invoice selections permit date-only filters and clearing every filter restores the full list', function () {
    $user = User::factory()->create();
    $tariff = Tariff::factory()->create();
    Invoice::factory()->recycle($tariff)->create(['status' => 'issued', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31']);
    Invoice::factory()->recycle($tariff)->create(['status' => 'draft', 'period_end' => '2026-11-07']);
    $all = ['customer_id' => 'all', 'billing_cycle' => 'all', 'status' => 'all'];
    $this->actingAs($user)->get(route('invoices.index', [...$all, 'from' => '2026-10-31', 'to' => '2026-10-31']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('invoices.data', 1)->where('filters.from', '2026-10-31')->where('filters.to', '2026-10-31'));
    $this->get(route('invoices.index', $all))->assertOk()->assertInertia(fn (Assert $page) => $page->where('invoices.total', 2));
    $this->get(route('invoices.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('invoices.total', 2));
});

test('customer search and status stay applied through pagination and can be cleared', function () {
    $user = User::factory()->create();
    Customer::factory()->count(21)->inactive()->create(['name' => 'فادي']);
    Customer::factory()->create(['name' => 'فادي']);
    Customer::factory()->inactive()->create(['name' => 'Other']);
    $filters = ['search' => 'فادي', 'status' => 'inactive'];
    $first = $this->actingAs($user)->get(route('customers.index', $filters))->assertOk();
    $first->assertInertia(fn (Assert $page) => $page->where('filters', $filters)->where('customers.total', 21)->has('customers.data', 10));
    $this->get($first->inertiaProps('customers.next_page_url'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters', $filters)->where('customers.current_page', 2)->has('customers.data', 10));
    $this->get(route('customers.index', ['search' => 'فادي', 'status' => 'all']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('customers.current_page', 1)->where('customers.total', 22)->where('filters.search', 'فادي')->where('filters.status', ''));
    $this->get(route('customers.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('customers.total', 23));
});

test('invalid list filters produce field validation errors instead of silently ignoring the input', function () {
    $this->actingAs(User::factory()->create());
    $this->get(route('invoices.index', ['from' => '2026-11-07', 'to' => '2026-11-01']))->assertSessionHasErrors('to');
    $this->get(route('invoices.index', ['customer_id' => 999999, 'billing_cycle' => 'bad', 'status' => 'bad']))->assertSessionHasErrors(['customer_id', 'billing_cycle', 'status']);
    $this->get(route('customers.index', ['search' => str_repeat('x', 101), 'status' => 'bad']))->assertSessionHasErrors(['search', 'status']);
});
