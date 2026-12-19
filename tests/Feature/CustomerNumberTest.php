<?php

use App\Actions\SaveCustomer;
use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;

test('automatic customer numbers skip legacy collisions and remain unique', function () {
    $owner = User::factory()->create(['role' => UserRole::Owner]);
    $legacy = Customer::factory()->create(['code' => 'C-000001']);
    $data = Arr::except(Customer::factory()->raw(), ['code']);

    $this->actingAs($owner)->post(route('customers.store'), $data)->assertSessionHasNoErrors();
    $this->post(route('customers.store'), $data)->assertSessionHasNoErrors();

    expect(Customer::query()->orderBy('id')->pluck('code')->all())->toBe(['C-000001', 'C-000002', 'C-000003']);
    expect($legacy->refresh()->code)->toBe('C-000001');
    expect(BusinessSetting::current()->next_customer_number)->toBe(4);
    $this->assertDatabaseCount('audit_events', 2);
});

test('customer updates retain the generated code and reject attempts to edit it', function () {
    $owner = User::factory()->create(['role' => UserRole::Owner, 'locale' => 'en']);
    $customer = Customer::factory()->create(['code' => 'LEGACY-42']);
    $data = Arr::except(Customer::factory()->raw(), ['code']);

    $this->actingAs($owner)->put(route('customers.update', $customer), $data)->assertSessionHasNoErrors();
    $this->put(route('customers.update', $customer), [...$data, 'code' => 'C-999999'])->assertSessionHasErrors(['code' => 'Customer codes are assigned automatically and cannot be edited.']);

    expect($customer->refresh()->code)->toBe('LEGACY-42');
    expect(BusinessSetting::current()->next_customer_number)->toBe(1);
    expect(AuditEvent::query()->sole()->details['after']['code'])->toBe('LEGACY-42');
});

test('a failed customer creation rolls back both the record and its number', function () {
    $missingActor = User::factory()->make(['id' => 99999]);
    $data = Customer::factory()->raw();

    expect(fn () => app(SaveCustomer::class)->handle($missingActor, $data))->toThrow(QueryException::class);

    $this->assertDatabaseCount('customers', 0);
    $this->assertDatabaseCount('audit_events', 0);
    expect(BusinessSetting::current()->next_customer_number)->toBe(1);
    $owner = User::factory()->create(['role' => UserRole::Owner]);
    expect(app(SaveCustomer::class)->handle($owner, $data)->code)->toBe('C-000001');
});
