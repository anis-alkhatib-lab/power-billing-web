<?php

use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\Hash;

function adminUserData(array $changes = []): array
{
    return ['name' => 'New accountant', 'username' => 'office.accountant', 'role' => 'accountant', 'is_active' => true, 'password' => 'long-local-password', 'password_confirmation' => 'long-local-password', 'current_password' => 'password', ...$changes];
}

test('owners create users without exposing credentials in audit history', function () {
    $owner = User::factory()->create(['role' => UserRole::Owner]);
    $this->actingAs($owner)->post(route('users.store'), adminUserData())->assertSessionHasNoErrors()->assertRedirect(route('users.index'));
    $user = User::query()->where('username', 'office.accountant')->sole();
    expect($user->role)->toBe(UserRole::Accountant);
    expect(Hash::check('long-local-password', $user->password))->toBeTrue();
    expect(json_encode(AuditEvent::query()->sole()->details))->not->toContain('long-local-password');
});

test('the last active owner cannot be demoted or disabled', function (array $changes) {
    $owner = User::factory()->create(['role' => UserRole::Owner]);
    $this->actingAs($owner)->put(route('users.update', $owner), adminUserData(['username' => $owner->username, ...$changes]))->assertSessionHasErrors('role');
    expect($owner->refresh()->role)->toBe(UserRole::Owner);
    expect($owner->is_active)->toBeTrue();
})->with([[['role' => 'auditor']], [['role' => 'owner', 'is_active' => false]]]);

test('non owners cannot change users settings tariffs or backups', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);
    $this->actingAs($user)->get(route('users.index'))->assertForbidden();
    $this->post(route('users.store'), adminUserData())->assertForbidden();
    $this->put(route('settings.update'), [])->assertForbidden();
    $this->post(route('tariffs.store'), [])->assertForbidden();
    $this->post(route('backups.store'))->assertForbidden();
    $this->post(route('backups.restore'), [])->assertForbidden();
})->with([UserRole::Accountant, UserRole::Auditor]);

test('disabled users cannot log in or keep using an existing session', function () {
    $user = User::factory()->create(['is_active' => false]);
    $this->post(route('login'), ['username' => $user->username, 'password' => 'password'])->assertSessionHasErrors('username');
    $this->actingAs($user)->get(route('customers.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('an owner can configure identity numbering due dates and language', function () {
    $owner = User::factory()->create(['role' => UserRole::Owner]);
    $data = BusinessSetting::current()->only(['company_name', 'company_address', 'company_phone', 'billing_language', 'timezone', 'currency', 'exchange_policy', 'invoice_prefix', 'receipt_prefix', 'due_days']);
    $this->actingAs($owner)->put(route('settings.update'), [...$data, 'company_name' => 'Damascus power', 'billing_language' => 'bilingual', 'due_days' => 30, 'next_invoice_number' => 999])->assertSessionHasNoErrors();
    expect(BusinessSetting::current()->company_name)->toBe('Damascus power');
    expect(BusinessSetting::current()->next_invoice_number)->toBe(1);
    $this->assertDatabaseHas('audit_events', ['action' => 'settings.updated']);
});

test('user administration requires the owners current password', function () {
    $owner = User::factory()->create(['role' => UserRole::Owner]);
    $this->actingAs($owner)->post(route('users.store'), adminUserData(['current_password' => 'wrong']))->assertSessionHasErrors('current_password');
    $this->assertDatabaseCount('users', 1);
});
