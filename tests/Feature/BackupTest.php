<?php

use App\Actions\LocalBackup;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function withBackupDatabase(callable $callback): void
{
    $original = DB::getDefaultConnection();
    $directory = storage_path('framework/testing/backup-'.Str::uuid());
    File::ensureDirectoryExists($directory);
    touch($directory.'/live.sqlite');
    config(['database.connections.backup_testing' => ['driver' => 'sqlite', 'database' => $directory.'/live.sqlite', 'foreign_key_constraints' => true], 'billing.backup_directory' => $directory.'/archives']);
    DB::setDefaultConnection('backup_testing');
    try {
        Artisan::call('migrate', ['--database' => 'backup_testing', '--force' => true, '--no-interaction' => true]);
        $callback(app(LocalBackup::class), $directory);
    } finally {
        DB::purge('backup_testing');
        DB::setDefaultConnection($original);
        File::deleteDirectory($directory);
    }
}

test('backup restoration preserves financial data clears sessions and retains a recovery copy', function () {
    withBackupDatabase(function (LocalBackup $backup): void {
        $owner = User::factory()->create(['role' => UserRole::Owner, 'remember_token' => Str::random(60)]);
        $customer = Customer::factory()->create(['name' => 'Before']);
        Payment::factory()->create(['customer_id' => $customer->id, 'syp_minor' => 12345]);
        $archive = $backup->create();
        $customer->update(['name' => 'After']);
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
        $staged = $backup->inspect($archive);
        expect($staged['customers'])->toBe(1);
        expect($staged['payments'])->toBe(1);
        $recovery = $backup->restore($staged['path'], $staged['hash'], $owner);
        expect(Customer::query()->sole()->name)->toBe('Before');
        expect(Payment::query()->sole()->syp_minor)->toBe(12345);
        expect(DB::table('sessions')->count())->toBe(0);
        expect($owner->refresh()->remember_token)->toBeNull();
        expect(is_file($recovery))->toBeTrue();
        expect(AuditEvent::query()->sole()->action)->toBe('backup.restored');
        $recoveryDetails = $backup->inspect($recovery);
        expect(is_file($recoveryDetails['path']))->toBeTrue();
    });
});

test('corrupted archives cannot modify current data', function () {
    withBackupDatabase(function (LocalBackup $backup, string $directory): void {
        User::factory()->create(['role' => UserRole::Owner]);
        Customer::factory()->create(['name' => 'Protected']);
        file_put_contents($directory.'/bad.zip', 'not an archive');
        expect(fn () => $backup->inspect($directory.'/bad.zip'))->toThrow(ValidationException::class);
        expect(Customer::query()->sole()->name)->toBe('Protected');
    });
});

test('staged backup tampering is rejected before live data changes', function () {
    withBackupDatabase(function (LocalBackup $backup): void {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        Customer::factory()->create(['name' => 'Protected']);
        $staged = $backup->inspect($backup->create());
        file_put_contents($staged['path'], 'tampered');
        expect(fn () => $backup->restore($staged['path'], $staged['hash'], $owner))->toThrow(ValidationException::class);
        expect(Customer::query()->sole()->name)->toBe('Protected');
    });
});

test('a backup from a different encryption key is rejected', function () {
    withBackupDatabase(function (LocalBackup $backup): void {
        User::factory()->create(['role' => UserRole::Owner]);
        $archive = $backup->create();
        config(['app.key' => 'different-key']);
        expect(fn () => $backup->inspect($archive))->toThrow(ValidationException::class);
    });
});

test('restore requires explicit confirmation and the current owner password', function () {
    $owner = User::factory()->create(['role' => UserRole::Owner]);
    $this->actingAs($owner)->post(route('backups.restore'), ['token' => (string) Str::uuid(), 'current_password' => 'wrong'])->assertSessionHasErrors(['confirmation', 'current_password']);
    $this->assertModelExists($owner);
});

test('restoration rejects allocations exceeding payment or invoice amounts', function (int $paymentAmount, int $invoiceAmount, string $status) {
    withBackupDatabase(function (LocalBackup $backup) use ($paymentAmount, $invoiceAmount, $status): void {
        User::factory()->create(['role' => UserRole::Owner]);
        $customer = Customer::factory()->create(['name' => 'Protected']);
        $invoice = Invoice::factory()->create(['customer_id' => $customer->id, 'status' => $status, 'total_minor' => $invoiceAmount]);
        $payment = Payment::factory()->create(['customer_id' => $customer->id, 'syp_minor' => $paymentAmount]);
        PaymentAllocation::query()->create(['invoice_id' => $invoice->id, 'payment_id' => $payment->id, 'amount_minor' => 600]);
        $archive = $backup->create();

        expect(fn () => $backup->inspect($archive))->toThrow(ValidationException::class);

        expect(Customer::query()->sole()->name)->toBe('Protected');
    });
})->with([
    'payment exceeded' => [500, 1000, 'issued'],
    'invoice exceeded' => [1000, 500, 'issued'],
    'unissued invoice' => [1000, 1000, 'draft'],
]);

test('backup endpoints require an owner and reject an auditor before touching files', function () {
    $name = 'power-billing-'.Str::uuid().'.zip';
    $this->get(route('backups.download', $name))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['role' => UserRole::Auditor]));
    $this->get(route('backups.index'))->assertForbidden();
    $this->get(route('backups.download', $name))->assertForbidden();
    $this->post(route('backups.store'))->assertForbidden();
    $this->post(route('backups.inspect'))->assertForbidden();
    $this->post(route('backups.restore'))->assertForbidden();
});

test('workspace requests return a temporary error while a restore holds the lock', function () {
    $lock = fopen(config('billing.workspace_lock'), 'c');
    expect(flock($lock, LOCK_EX | LOCK_NB))->toBeTrue();
    try {
        $this->get(route('login'))->assertServiceUnavailable();
    } finally {
        fclose($lock);
    }

    $this->get(route('login'))->assertOk();
});

test('owners can download and stage a backup without exposing internal restore metadata', function () {
    withBackupDatabase(function (LocalBackup $backup): void {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        Customer::factory()->create(['name' => 'Before modification']);
        $archive = $backup->create();
        $this->actingAs($owner)->get(route('backups.download', basename($archive)))
            ->assertDownload(basename($archive))
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->post(route('backups.inspect'), [
            'backup' => new UploadedFile($archive, 'backup.zip', 'application/zip', null, true),
        ])->assertSessionHasNoErrors();
        $this->get(route('backups.index'))->assertInertia(fn (Assert $page) => $page
            ->where('staged.customers', 1)->has('staged.token')->missing('staged.path')->missing('staged.hash')->missing('staged.actor'));

        $staged = session('restore_backup');
        $data = ['token' => $staged['token'], 'confirmation' => '1', 'current_password' => 'password'];
        $this->withSession(['restore_backup' => [...$staged, 'actor' => $owner->id + 1]])
            ->post(route('backups.restore'), $data)->assertStatus(419);
        $this->withSession(['restore_backup' => $staged])
            ->post(route('backups.restore'), $data)->assertConflict();
        $this->assertDatabaseCount('customers', 1);

        Customer::query()->update(['name' => 'Changed after backup']);
        config(['session.driver' => 'database', 'session.connection' => 'backup_testing']);
        $this->withSession(['restore_backup' => $staged])
            ->post(route('backups.restore'), $data)->assertRedirect(route('login'));
        $this->assertGuest();
        expect(Customer::query()->sole()->name)->toBe('Before modification');
    });
});
