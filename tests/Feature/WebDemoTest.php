<?php

use App\Actions\BuildProfitReport;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StaffExpense;
use App\Models\Tariff;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('demo mode denies administrative and destructive requests even to an owner', function () {
    config(['billing.demo' => true]);
    $owner = User::factory()->create(['role' => UserRole::Owner]);
    $customer = Customer::factory()->create();
    $invoice = Invoice::factory()->create(['status' => 'issued', 'customer_id' => $customer->id]);
    $payment = Payment::factory()->create(['customer_id' => $customer->id]);
    $this->actingAs($owner);

    foreach (['backups.index', 'settings.system', 'tariffs.index', 'users.index', 'users.create', 'profile.edit', 'security.edit'] as $name) {
        $this->get(route($name))->assertForbidden();
    }
    $this->get(route('backups.download', ['name' => 'power-billing-'.Str::uuid().'.zip']))->assertForbidden();
    foreach (['backups.store', 'backups.inspect', 'backups.restore', 'users.store', 'tariffs.store'] as $name) {
        $this->post(route($name))->assertForbidden();
    }
    $this->put(route('settings.update'))->assertForbidden();
    $this->put(route('users.update', $owner))->assertForbidden();
    $this->put(route('user-password.update'))->assertForbidden();
    $this->patch(route('profile.update'))->assertForbidden();
    $this->delete(route('profile.destroy'))->assertForbidden();
    $this->post(route('invoices.cancel', $invoice), ['reason' => 'Cancellation'])->assertForbidden();
    $this->post(route('invoices.replace', $invoice), ['reason' => 'Replacement', 'current_reading' => '100'])->assertForbidden();
    $this->post(route('payments.reverse', $payment), ['reason' => 'Reversal'])->assertForbidden();

    $this->put(route('customers.update', $customer), [...$customer->getAttributes(), 'code' => null, 'status' => 'inactive'])->assertForbidden();
    expect($customer->refresh()->status)->toBe('active');
    expect($invoice->refresh()->status)->toBe('issued');
    $this->assertDatabaseCount('payment_reversals', 0);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('demoMode', true)->where('auth.canManageSettings', false)->where('backupStatus', null));
    $this->get(route('invoices.create'))->assertOk();
    $this->post(route('staff-expenses.store'), ['amount' => '125.25', 'reason' => 'Meter inspection', 'spent_on' => now()->toDateString(), 'request_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('staff_expenses', ['amount_minor' => 12525]);
    $this->artisan('billing:create-owner')->assertFailed();
});

test('demo data is development only and seeds once with reconcilable financial activity', function () {
    config(['billing.demo' => true]);
    expect(fn () => $this->seed(DemoSeeder::class))->toThrow(RuntimeException::class, 'Demo seeding requires a local SQLite workspace');
    $this->assertDatabaseCount('users', 0);

    $this->travelTo(now()->setDate(2026, 12, 19));
    $this->app->instance('env', 'local');
    try {
        config(['billing.demo' => false]);
        expect(fn () => $this->seed(DemoSeeder::class))->toThrow(RuntimeException::class);
        config(['billing.demo' => true]);
        $this->seed(DemoSeeder::class);
        $invoiceCount = Invoice::query()->count();
        $paymentCount = Payment::query()->count();
        $this->seed(DemoSeeder::class);
        $this->assertDatabaseCount('invoices', $invoiceCount);
        $this->assertDatabaseCount('payments', $paymentCount);
    } finally {
        $this->app->instance('env', 'testing');
    }

    expect(Customer::query()->where('category', 'household')->count())->toBe(90);
    expect(Customer::query()->where('category', 'commercial')->count())->toBe(30);
    expect(Tariff::query()->count())->toBe(3);
    expect(StaffExpense::query()->whereNotNull('paid_at')->count())->toBe(20);
    expect(StaffExpense::query()->whereNull('paid_at')->count())->toBe(4);
    expect($invoiceCount)->toBeGreaterThan(600);
    $billed = Invoice::query()->withSum('allocations', 'amount_minor')->get();
    expect($billed->contains(fn (Invoice $invoice) => (int) $invoice->getAttribute('allocations_sum_amount_minor') === 0))->toBeTrue();
    expect($billed->contains(fn (Invoice $invoice) => (int) $invoice->getAttribute('allocations_sum_amount_minor') === $invoice->total_minor))->toBeTrue();
    expect($billed->contains(function (Invoice $invoice) {
        $paid = (int) $invoice->getAttribute('allocations_sum_amount_minor');

        return $paid > 0 && $paid < $invoice->total_minor;
    }))->toBeTrue();
    $report = app(BuildProfitReport::class)->handle([]);
    expect($report['rows'])->toHaveCount(6);
    expect($report['totals']['Invoice revenue'])->toBe((int) $billed->sum('total_minor'));
    expect($report['totals']['Payments received'])->toBe((int) DB::table('payment_allocations')->sum('amount_minor'));
});

test('seeded credentials and existing sessions are disabled when demo mode is off', function () {
    $user = User::factory()->create(['role' => UserRole::Owner]);
    AuditEvent::record($user, User::DEMO_SEEDED, $user);

    $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])->assertSessionHasErrors('username');
    $this->assertGuest();
    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('demo visitors choose a browser language independently of the shared account', function () {
    config(['billing.demo' => true]);
    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)->post(route('locale.update'), ['locale' => 'ar'])->assertCookie('locale', 'ar');
    expect($user->refresh()->locale)->toBe('en');
    $this->withCookie('locale', 'ar')->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('locale', 'ar')->where('direction', 'rtl'));
});
