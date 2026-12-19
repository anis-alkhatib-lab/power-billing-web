<?php

namespace App\Actions;

use App\Models\Invoice;
use App\Models\User;
use App\Repositories\BillingRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PayOutstandingInvoices
{
    public function __construct(private BillingRepository $records, private AllocateCredit $allocate, private RecordPayment $record) {}

    public function handle(User $actor): void
    {
        DB::transaction(function () use ($actor): void {
            $customerIds = Invoice::query()->where('status', 'issued')->distinct()->orderBy('customer_id')->pluck('customer_id');
            foreach ($customerIds as $customerId) {
                $this->records->lockCustomer((int) $customerId);
                $this->allocate->handle($actor, (int) $customerId);
                $remaining = max(0, $this->records->balance((int) $customerId));
                while ($remaining > 0) {
                    $amount = min($remaining, 99999999999999);
                    $this->record->handle($actor, [
                        'customer_id' => (int) $customerId,
                        'currency' => 'SYP',
                        'amount' => Money::decimal($amount),
                        'exchange_rate' => null,
                        'received_on' => now()->toDateString(),
                        'notes' => __('ui.Pay all outstanding invoices'),
                        'request_key' => (string) Str::uuid(),
                    ]);
                    $remaining -= $amount;
                }
            }
        }, 3);
    }
}
