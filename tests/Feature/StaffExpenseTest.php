<?php

use App\Actions\PayStaffExpenses;
use App\Actions\RecordStaffExpense;
use App\Models\AuditEvent;
use App\Models\StaffExpense;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function staffExpenseData(array $changes = []): array
{
    return ['amount' => '125.01', 'reason' => 'Office supplies', 'spent_on' => '2026-10-01', 'request_key' => (string) Str::uuid(), ...$changes];
}

test('staff expense permissions allow every active role to submit and only billing staff to pay', function (UserRole $role, bool $canPay) {
    $gate = Gate::forUser(User::factory()->make(['role' => $role]));
    expect($gate->allows('viewAny', StaffExpense::class))->toBeTrue();
    expect($gate->allows('create', StaffExpense::class))->toBeTrue();
    expect($gate->allows('payAll', StaffExpense::class))->toBe($canPay);
})->with([[UserRole::Owner, true], [UserRole::Accountant, true], [UserRole::Auditor, false]]);

test('an auditor records their own expense and the dashboard shows the amount awaiting reimbursement', function () {
    $actor = User::factory()->create();
    $other = User::factory()->create();
    $data = staffExpenseData(['user_id' => $other->id, 'paid_by' => $other->id, 'paid_at' => '2026-10-01 00:00:00']);
    $this->actingAs($actor)->post(route('staff-expenses.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('staff-expenses.index'));

    $expense = StaffExpense::query()->sole();
    expect($expense)->toMatchArray(['user_id' => $actor->id, 'amount_minor' => 12501, 'reason' => 'Office supplies', 'spent_on' => '2026-10-01', 'paid_at' => null, 'paid_by' => null]);
    $this->assertDatabaseHas('audit_events', ['user_id' => $actor->id, 'action' => 'staff_expense.recorded', 'record_id' => $expense->id]);
    $this->get(route('staff-expenses.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff-expenses')->where('outstandingMinor', 12501)->where('expenses.data.0.user.id', $actor->id));
    $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('stats.staffExpensesMinor', 12501));
});

test('staff expense submissions cannot be replayed or assigned to another user', function () {
    $actor = User::factory()->create();
    $data = staffExpenseData();
    $this->actingAs($actor)->post(route('staff-expenses.store'), $data)->assertSessionHasNoErrors();
    $this->post(route('staff-expenses.store'), $data)->assertSessionHasNoErrors();
    $this->post(route('staff-expenses.store'), [...$data, 'amount' => '126'])->assertSessionHasErrors('amount');
    $this->actingAs(User::factory()->create())->post(route('staff-expenses.store'), $data)->assertSessionHasErrors('amount');
    $this->assertDatabaseCount('staff_expenses', 1);
    $this->assertDatabaseCount('audit_events', 1);
});

test('invalid staff expenses do not create financial records', function (array $changes, string $field) {
    $this->travelTo(now()->setDate(2026, 10, 12));
    $actor = User::factory()->create(['locale' => 'en']);
    $this->actingAs($actor)->post(route('staff-expenses.store'), staffExpenseData($changes))->assertSessionHasErrors($field);
    $this->assertDatabaseCount('staff_expenses', 0);
    $this->assertDatabaseCount('audit_events', 0);
})->with([
    [['amount' => '0'], 'amount'], [['amount' => '-1'], 'amount'],
    [['amount' => '1.001'], 'amount'], [['amount' => '1e3'], 'amount'],
    [['amount' => '1000000000'], 'amount'], [['amount' => ['5']], 'amount'],
    [['reason' => ''], 'reason'], [['reason' => str_repeat('a', 2001)], 'reason'],
    [['spent_on' => '2026-02-30'], 'spent_on'], [['spent_on' => '2026-10-13'], 'spent_on'],
    [['request_key' => 'invalid'], 'request_key'],
]);

test('owners and accountants reimburse all users and the dashboard expense card becomes zero', function (UserRole $role) {
    $this->travelTo(now()->setDate(2026, 10, 12)->startOfDay());
    $actor = User::factory()->create(['role' => $role]);
    $first = StaffExpense::factory()->create(['amount_minor' => 12501]);
    $second = StaffExpense::factory()->create(['amount_minor' => 5025]);
    $previous = StaffExpense::factory()->create(['paid_at' => '2026-10-01 10:00:00', 'paid_by' => $actor->id]);

    $this->actingAs($actor)->post(route('staff-expenses.pay-all'))->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

    expect($first->refresh())->toMatchArray(['paid_at' => now()->toDateTimeString(), 'paid_by' => $actor->id, 'amount_minor' => 12501]);
    expect($second->refresh()->paid_by)->toBe($actor->id);
    expect($previous->refresh()->paid_at)->toBe('2026-10-01 10:00:00');
    $this->assertDatabaseCount('staff_expenses', 3);
    expect(AuditEvent::query()->where('action', 'staff_expense.paid')->count())->toBe(2);
    $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('stats.staffExpensesMinor', 0)->where('stats.paidExpensesMinor', 30026));
    $this->get(route('dashboard', ['from' => '2026-10-12', 'to' => '2026-10-12']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('stats.paidExpensesMinor', 17526));
    $this->post(route('staff-expenses.pay-all'))->assertRedirect(route('dashboard'));
    $this->assertDatabaseCount('audit_events', 2);
})->with([UserRole::Owner, UserRole::Accountant]);

test('guests cannot access staff expenses and auditors cannot reimburse them', function () {
    $expense = StaffExpense::factory()->create();
    $this->get(route('staff-expenses.index'))->assertRedirect(route('login'));
    $this->post(route('staff-expenses.store'), staffExpenseData())->assertRedirect(route('login'));
    $this->post(route('staff-expenses.pay-all'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->post(route('staff-expenses.pay-all'))->assertForbidden();
    expect($expense->refresh()->paid_at)->toBeNull();
    $this->assertDatabaseCount('audit_events', 0);
});

test('staff expense recording and reimbursement roll back on failed persistence', function () {
    $missingActor = User::factory()->make(['id' => 9999]);
    expect(fn () => app(RecordStaffExpense::class)->handle($missingActor, staffExpenseData()))->toThrow(QueryException::class);
    $this->assertDatabaseCount('staff_expenses', 0);
    $expense = StaffExpense::factory()->create();
    expect(fn () => app(PayStaffExpenses::class)->handle($missingActor))->toThrow(QueryException::class);
    expect($expense->refresh()->paid_at)->toBeNull();
    $this->assertDatabaseCount('audit_events', 0);
});

test('staff expense history cannot be altered or deleted', function () {
    $expense = StaffExpense::factory()->create();
    expect(fn () => $expense->update(['amount_minor' => 1]))->toThrow(LogicException::class);
    expect(fn () => $expense->delete())->toThrow(LogicException::class);
    expect($expense->refresh()->amount_minor)->toBe(12500);
});
