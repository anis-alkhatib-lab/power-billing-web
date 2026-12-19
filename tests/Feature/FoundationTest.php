<?php

use App\Actions\InitializeOwner;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;

function ownerSetupData(): array
{
    return ['name' => 'Office Owner', 'username' => 'office.owner', 'password' => 'a-long-local-password', 'password_confirmation' => 'a-long-local-password'];
}

test('a fresh workspace opens the localized login and has no web owner setup', function () {
    $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/login')->where('locale', 'ar')->where('direction', 'rtl'));
    $this->get('/setup')->assertNotFound();
    $this->post('/setup', ownerSetupData())->assertNotFound();
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('application_initializations', 0);
});

test('the console provisions an owner with a hashed password who can sign in', function () {
    Http::preventStrayRequests();

    $this->artisan('billing:create-owner')
        ->expectsQuestion('Owner name', 'Office Owner')
        ->expectsQuestion('Username', 'Office.Owner')
        ->expectsQuestion('Password (at least 12 characters)', 'a-long-local-password')
        ->expectsQuestion('Confirm password', 'a-long-local-password')
        ->assertSuccessful();

    $user = User::query()->sole();
    expect($user->role)->toBe(UserRole::Owner);
    expect($user->username)->toBe('office.owner');
    expect(Hash::check('a-long-local-password', $user->password))->toBeTrue();
    $this->assertGuest();
    $this->post(route('login.store'), ['username' => $user->username, 'password' => 'a-long-local-password'])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('application_initializations', ['id' => 1]);
    Http::assertNothingSent();
});

test('initialization normalizes usernames and ignores supplied privileges and email', function () {
    app(InitializeOwner::class)->handle([...ownerSetupData(), 'username' => 'Office.Owner', 'role' => 'auditor', 'email' => 'injected@example.com'], 'ar');

    $this->assertDatabaseHas('users', ['username' => 'office.owner', 'role' => 'owner', 'email' => null]);
});

test('setup rejects invalid input without claiming the installation', function (array $changes, string $field) {
    try {
        app(InitializeOwner::class)->handle([...ownerSetupData(), ...$changes], 'ar');
        $this->fail('Invalid owner details were accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('application_initializations', 0);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'long name' => [['name' => str_repeat('x', 256)], 'name'],
    'short username' => [['username' => 'ab'], 'username'],
    'non text username' => [['username' => ['office']], 'username'],
    'invalid username' => [['username' => 'office owner'], 'username'],
    'long username' => [['username' => str_repeat('x', 51)], 'username'],
    'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
    'confirmation mismatch' => [['password_confirmation' => 'different-password'], 'password'],
]);

test('setup returns an Arabic validation message', function () {
    expect(fn () => app(InitializeOwner::class)->handle([], 'ar'))->toThrow(ValidationException::class, 'حقل الاسم مطلوب.');
});

test('an existing workspace has no guest owner initialization', function () {
    User::factory()->create();

    $this->post('/setup', ownerSetupData())->assertNotFound();
    $this->get('/setup')->assertNotFound();
    $this->assertDatabaseCount('users', 1);
});

test('a committed setup claim rejects a competing initialization', function () {
    DB::table('application_initializations')->insert(['id' => 1, 'completed_at' => now()]);

    expect(fn () => app(InitializeOwner::class)->handle(ownerSetupData(), 'ar'))->toThrow(HttpException::class);

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('application_initializations', 1);
});

test('a failed initialization rolls back its claim', function () {
    User::factory()->create();

    expect(fn () => app(InitializeOwner::class)->handle(ownerSetupData(), 'ar'))->toThrow(HttpException::class);

    $this->assertDatabaseCount('application_initializations', 0);
    $this->assertDatabaseCount('users', 1);
});

test('roles enforce the foundation permissions', function (UserRole $role, bool $settings, bool $billing) {
    $user = User::factory()->create(['role' => $role]);

    expect(Gate::forUser($user)->allows('manage-settings'))->toBe($settings);
    expect(Gate::forUser($user)->allows('manage-billing'))->toBe($billing);
})->with([
    'owner' => [UserRole::Owner, true, true],
    'accountant' => [UserRole::Accountant, false, true],
    'auditor' => [UserRole::Auditor, false, false],
]);

test('system settings reject non owners', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get(route('settings.system'))->assertForbidden();
})->with([UserRole::Accountant, UserRole::Auditor]);

test('system settings require login and are available to the owner', function () {
    $this->get(route('settings.system'))->assertRedirect(route('login'));
    $owner = User::factory()->create(['role' => UserRole::Owner]);

    $this->actingAs($owner)->get(route('settings.system'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/system')->where('auth.canManageSettings', true));
});

test('profile updates cannot elevate privileges or change the login username', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Updated', 'email' => null, 'role' => 'owner', 'username' => 'hijacked'])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->role)->toBe(UserRole::Auditor);
    expect($user->username)->not->toBe('hijacked');
});

test('language selection persists for guests', function () {
    $this->post(route('locale.update'), ['locale' => 'en'])->assertCookie('locale', 'en');
    $this->withCookie('locale', 'en')->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'en')->where('direction', 'ltr'));
});

test('language selection persists on the user and takes precedence over the cookie', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('locale.update'), ['locale' => 'en'])->assertSessionHasNoErrors();

    $this->assertDatabaseHas('users', ['id' => $user->id, 'locale' => 'en']);
    $this->withCookie('locale', 'ar')->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('locale', 'en')->where('direction', 'ltr')->where('translations.Dashboard', 'Dashboard'));
});

test('unsupported locales cannot change the saved preference', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('locale.update'), ['locale' => '../../bad'])->assertSessionHasErrors('locale');

    $this->assertDatabaseHas('users', ['id' => $user->id, 'locale' => 'ar']);
});

test('sidebar collapse survives page reloads', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->withUnencryptedCookie('sidebar_state', 'false')->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('sidebarOpen', false));
});

test('public registration and email password recovery are disabled', function () {
    $this->post('/register', [])->assertNotFound();
    $this->post('/forgot-password', [])->assertNotFound();
});
