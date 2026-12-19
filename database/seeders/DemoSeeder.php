<?php

namespace Database\Seeders;

use App\Actions\InitializeOwner;
use App\Actions\IssueInvoice;
use App\Actions\Money;
use App\Actions\PayStaffExpenses;
use App\Actions\RecordPayment;
use App\Actions\RecordStaffExpense;
use App\Actions\SaveCustomer;
use App\Actions\SaveInvoice;
use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Tariff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(
        InitializeOwner $initialize,
        SaveCustomer $saveCustomer,
        SaveInvoice $saveInvoice,
        IssueInvoice $issueInvoice,
        RecordPayment $recordPayment,
        RecordStaffExpense $recordExpense,
        PayStaffExpenses $payExpenses,
    ): void {
        if (! app()->isLocal() || ! config('billing.demo') || DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Demo seeding requires a local SQLite workspace with BILLING_DEMO_MODE=true.');
        }

        $today = now()->startOfDay();
        $firstMonth = $today->startOfMonth()->subMonths(5);

        DB::transaction(function () use ($initialize, $saveCustomer, $saveInvoice, $issueInvoice, $recordPayment, $recordExpense, $payExpenses, $today, $firstMonth): void {
            if (AuditEvent::query()->where('action', User::DEMO_SEEDED)->exists()) {
                return;
            }
            if (User::query()->exists() || Customer::query()->exists() || Tariff::query()->exists()) {
                throw new RuntimeException('Use a fresh database for the demo.');
            }

            $actor = CarbonImmutable::withTestNow($firstMonth, fn () => $initialize->handle([
                'name' => 'Power Billing Demo',
                'username' => 'demo',
                'password' => 'PowerBilling-Demo2026!',
                'password_confirmation' => 'PowerBilling-Demo2026!',
            ], 'en'));

            BusinessSetting::current()->update(['company_name' => 'Barada Power Cooperative', 'company_address' => 'Damascus, Syria']);

            foreach ([['185.00', '420.00'], ['198.50', '455.00'], ['215.75', '480.00']] as $step => [$energy, $ampere]) {
                Tariff::query()->create([
                    'effective_on' => $firstMonth->addMonths(2 * $step)->toDateString(),
                    'energy_rate' => $energy,
                    'ampere_rate' => $ampere,
                ]);
            }

            $customers = [];
            $readings = [];
            for ($month = 0; $month < 6; $month++) {
                $start = $firstMonth->addMonths($month);
                $end = $start->endOfMonth()->startOfDay()->min($today);
                $newCustomers = [83, 12, 9, 7, 5, 4][$month];
                for ($i = 0; $i < $newCustomers; $i++) {
                    $number = count($customers) + 1;
                    $readings[$number] = 100 + $number * 31;
                    $customers[$number] = CarbonImmutable::withTestNow($start, fn () => $this->customer($saveCustomer, $actor, $number, $readings[$number], $start->toDateString()));
                }

                foreach (['Meter inspection transport', 'Service call supplies', 'Receipt paper and printing', 'Distribution panel maintenance'] as $i => $reason) {
                    $date = $start->addDays($i * 6 + 2)->min($end);
                    CarbonImmutable::withTestNow($date, fn () => $recordExpense->handle($actor, [
                        'amount' => Money::decimal((11000 + $i * 3600 + $month * 650) * 100),
                        'reason' => $reason,
                        'spent_on' => $date->toDateString(),
                        'request_key' => (string) Str::uuid(),
                    ]));
                }

                CarbonImmutable::withTestNow($end, function () use ($customers, &$readings, $actor, $saveInvoice, $issueInvoice, $recordPayment, $start, $end, $month): void {
                    foreach ($customers as $number => $customer) {
                        $usage = ($customer->category === 'commercial' ? 140 : 32) + ($number * 17 + $month * 13) % 92;
                        $readings[$number] += max(1, intdiv($usage * $end->day, $end->daysInMonth));
                        $invoice = $saveInvoice->handle($actor, [
                            'customer_id' => $customer->id,
                            'billing_cycle' => 'monthly',
                            'period_start' => $start->toDateString(),
                            'period_end' => $end->toDateString(),
                            'reading_on' => $end->toDateString(),
                            'current_reading' => $readings[$number].'.'.sprintf('%03d', $number * 7 % 1000),
                        ]);
                        $invoice = $issueInvoice->handle($actor, $invoice);

                        $group = ($number * 7 + $month) % 20;
                        $amount = match (true) {
                            $group < ($month < 4 ? 18 : 13) => $invoice->total_minor,
                            $group < ($month < 4 ? 19 : 17) => intdiv($invoice->total_minor, 2),
                            default => 0,
                        };
                        if ($amount > 0) {
                            $recordPayment->handle($actor, [
                                'customer_id' => $customer->id,
                                'currency' => 'SYP',
                                'amount' => Money::decimal($amount),
                                'exchange_rate' => null,
                                'received_on' => $end->toDateString(),
                                'notes' => null,
                                'request_key' => (string) Str::uuid(),
                            ]);
                        }
                    }
                });

                if ($month < 5) {
                    CarbonImmutable::withTestNow($end, fn () => $payExpenses->handle($actor));
                }
            }

            AuditEvent::record($actor, User::DEMO_SEEDED, $actor, ['first_period' => $firstMonth->toDateString()]);
        }, 3);
    }

    private function customer(SaveCustomer $save, User $actor, int $number, int $opening, string $date): Customer
    {
        $firstNames = ['Lina', 'Omar', 'Salma', 'Tarek', 'Nour', 'Yara', 'Karim', 'Maya', 'Sami', 'Dima', 'Rami', 'Hala'];
        $lastNames = ['Nassar', 'Haddad', 'Darwish', 'Masri', 'Khalil', 'Farah', 'Saleh', 'Kanaan', 'Bakri', 'Mansour'];
        $areas = ['Al-Midan', 'Baramkeh', 'Bab Touma', 'Rukn al-Din', 'Al-Qanawat', 'Abu Rummaneh'];
        $businesses = ['Bakery', 'Tailoring', 'Grocery', 'Print Shop', 'Cafe', 'Repair Workshop'];
        $commercial = $number % 4 === 0;
        $name = $firstNames[($number - 1) % count($firstNames)].' '.$lastNames[intdiv($number - 1, count($firstNames))];
        $area = $areas[$number % count($areas)];

        return $save->handle($actor, [
            'name' => $name,
            'category' => $commercial ? 'commercial' : 'household',
            'shop_name' => $commercial ? $name.' '.$businesses[intdiv($number, 4) % count($businesses)] : null,
            'address' => 'Building '.(10 + $number).', '.$area.', Damascus',
            'area' => $area,
            'meter_reference' => sprintf('DEMO-%04d', $number),
            'amperes' => (string) ($commercial ? 12 + $number % 9 * 2 : 3 + $number % 8),
            'discount_type' => $number % 6 === 0 ? 'percentage' : 'none',
            'discount_value' => $number % 6 === 0 ? '10' : '0',
            'status' => 'active',
            'service_started_on' => $date,
            'opening_reading_on' => $date,
            'opening_reading' => (string) $opening,
        ]);
    }
}
