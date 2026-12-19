<?php

use App\Actions\SaveCustomer;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

function customerData(array $changes = []): array
{
    $data = Customer::factory()->raw();
    unset($data['code']);

    return [...$data, ...$changes];
}

test('customer access requires login', function () {
    $this->get(route('customers.index'))->assertRedirect(route('login'));
    $this->post(route('customers.store'), customerData())->assertRedirect(route('login'));
    $this->assertDatabaseCount('customers', 0);
});

test('customer permissions follow the role matrix', function (UserRole $role, bool $canWrite) {
    $user = User::factory()->make(['role' => $role]);
    $customer = Customer::factory()->make();
    $gate = Gate::forUser($user);

    expect($gate->allows('viewAny', Customer::class))->toBeTrue();
    expect($gate->allows('view', $customer))->toBeTrue();
    expect($gate->allows('create', Customer::class))->toBe($canWrite);
    expect($gate->allows('update', $customer))->toBe($canWrite);
    expect($gate->allows('delete', $customer))->toBeFalse();
})->with([[UserRole::Owner, true], [UserRole::Accountant, true], [UserRole::Auditor, false]]);

test('an accountant creates a customer with an audit record', function () {
    $user = User::factory()->create(['role' => UserRole::Accountant]);
    $data = customerData(['name' => 'فادي جحا', 'balance' => '999999']);

    $this->actingAs($user)->post(route('customers.store'), $data)->assertSessionHasNoErrors();

    $customer = Customer::query()->sole();
    expect($customer->code)->toBe('C-000001');
    expect($customer->name)->toBe('فادي جحا');
    expect($customer->getAttributes())->not->toHaveKey('balance');
    $event = AuditEvent::query()->sole();
    expect($event->action)->toBe('customer.created');
    expect($event->user_id)->toBe($user->id);
    expect($event->details['after']['name'])->toBe('فادي جحا');
});

test('auditors can read customers but cannot create or change them', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();

    $this->actingAs($user)->get(route('customers.show', $customer))->assertOk();
    $this->get(route('customers.create'))->assertForbidden();
    $this->get(route('customers.edit', $customer))->assertForbidden();
    $this->post(route('customers.store'), customerData())->assertForbidden();
    $this->put(route('customers.update', $customer), customerData(['status' => 'inactive']))->assertForbidden();

    expect($customer->refresh()->status)->toBe('active');
    $this->assertDatabaseCount('customers', 1);
    $this->assertDatabaseCount('audit_events', 0);
});

test('deactivation retains the customer and records previous values', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();

    $this->actingAs($user)->put(route('customers.update', $customer), [...$customer->only(array_keys(customerData())), 'status' => 'inactive'])
        ->assertSessionHasNoErrors()->assertRedirect(route('customers.show', $customer));

    expect($customer->refresh()->status)->toBe('inactive');
    expect(AuditEvent::query()->sole()->details['before']['status'])->toBe('active');
    $this->delete(route('customers.show', $customer))->assertMethodNotAllowed();
    $this->assertModelExists($customer);
});

test('manually supplied customer codes are rejected', function () {
    $user = User::factory()->create(['role' => UserRole::Accountant]);
    Customer::factory()->create(['code' => 'C-100']);

    $this->actingAs($user)->post(route('customers.store'), customerData(['code' => 'c-100']))
        ->assertSessionHasErrors(['code' => 'تعين رموز المشتركين تلقائياً ولا يمكن تعديلها.']);

    $this->assertDatabaseCount('customers', 1);
    $this->assertDatabaseCount('audit_events', 0);
});

test('invalid customer details do not create records', function (array $changes, string $field) {
    $user = User::factory()->create(['role' => UserRole::Accountant]);

    $this->actingAs($user)->post(route('customers.store'), customerData($changes))->assertSessionHasErrors($field);

    $this->assertDatabaseCount('customers', 0);
    $this->assertDatabaseCount('audit_events', 0);
})->with([
    'empty name' => [['name' => ''], 'name'],
    'invalid code' => [['code' => '<script>'], 'code'],
    'array code' => [['code' => ['C-1']], 'code'],
    'invalid category' => [['category' => 'other'], 'category'],
    'negative amperes' => [['amperes' => '-1'], 'amperes'],
    'zero amperes' => [['amperes' => '0'], 'amperes'],
    'negative reading' => [['opening_reading' => '-1'], 'opening_reading'],
    'scientific reading' => [['opening_reading' => '1e3'], 'opening_reading'],
    'invalid date' => [['opening_reading_on' => '2026-02-30'], 'opening_reading_on'],
    'reading before service' => [['opening_reading_on' => '2025-12-31'], 'opening_reading_on'],
    'excessive percentage' => [['discount_type' => 'percentage', 'discount_value' => '100.01'], 'discount_value'],
    'discount without type' => [['discount_type' => 'none', 'discount_value' => '5'], 'discount_value'],
    'invalid status' => [['status' => 'deleted'], 'status'],
]);

test('search and status filters work together', function () {
    $user = User::factory()->create();
    Customer::factory()->create(['name' => 'فادي جحا', 'code' => 'C-100']);
    Customer::factory()->inactive()->create(['name' => 'فادي قديم', 'code' => 'C-200']);
    Customer::factory()->create(['name' => 'Other']);

    $this->actingAs($user)->get(route('customers.index', ['search' => 'فادي', 'status' => 'active']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('customers/index')
        ->has('customers.data', 1)->where('customers.data.0.code', 'C-100')->where('filters.search', 'فادي'));
});

test('malformed search input returns validation errors', function () {
    $this->actingAs(User::factory()->create())->get(route('customers.index', ['search' => ['bad']]))
        ->assertSessionHasErrors('search');
});

test('audit events cannot be edited or deleted through the model', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    $event = AuditEvent::record($user, 'customer.created', $customer);

    expect(fn () => $event->update(['reason' => 'changed']))->toThrow(LogicException::class);
    expect(fn () => $event->delete())->toThrow(LogicException::class);
    $this->assertModelExists($event);
});

test('customer changes roll back when the audit record cannot be saved', function () {
    $user = User::factory()->make(['id' => 9999]);
    $customer = Customer::factory()->create(['name' => 'Original']);

    expect(fn () => app(SaveCustomer::class)->handle($user, ['name' => 'Changed'], $customer))->toThrow(QueryException::class);

    expect($customer->refresh()->name)->toBe('Original');
    $this->assertDatabaseCount('audit_events', 0);
});

test('customers can have optional rates and clear either override when edited', function () {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    $this->actingAs($actor)->post(route('customers.store'), customerData(['energy_rate' => '0', 'ampere_rate' => '7.25']))->assertSessionHasNoErrors();
    $customer = Customer::query()->sole();
    expect($customer)->toMatchArray(['energy_rate' => '0', 'ampere_rate' => '7.25']);
    $this->put(route('customers.update', $customer), customerData(['energy_rate' => '', 'ampere_rate' => '8']))->assertSessionHasNoErrors();
    expect($customer->refresh())->toMatchArray(['energy_rate' => null, 'ampere_rate' => '8']);
    $this->put(route('customers.update', $customer), customerData(['energy_rate' => '', 'ampere_rate' => '']))->assertSessionHasNoErrors();
    expect($customer->refresh())->toMatchArray(['energy_rate' => null, 'ampere_rate' => null]);
});

test('invalid customer override rates are rejected without saving', function (string $field, mixed $value) {
    $actor = User::factory()->create(['role' => UserRole::Accountant]);
    $this->actingAs($actor)->post(route('customers.store'), customerData([$field => $value]))->assertSessionHasErrors($field);
    $this->assertDatabaseCount('customers', 0);
})->with([
    ['energy_rate', '-1'], ['ampere_rate', '-1'],
    ['energy_rate', '1.001'], ['ampere_rate', '1.001'],
    ['energy_rate', '1e3'], ['ampere_rate', '1000000'],
    ['energy_rate', ['3']],
]);
