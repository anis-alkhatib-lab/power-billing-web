<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Repositories\BillingRepository;

class AllocateCredit
{
    public function __construct(private BillingRepository $records) {}

    /** Caller holds the customer write lock in a transaction. */
    public function handle(User $actor, int $customerId): void
    {
        $payments = Payment::query()->where('customer_id', $customerId)->whereDoesntHave('reversal')->withSum(['allocations' => fn ($query) => $query->whereHas('invoice', fn ($query) => $query->where('status', 'issued'))], 'amount_minor')->orderBy('id')->get();
        $invoices = Invoice::query()->where('customer_id', $customerId)->where('status', 'issued')->orderBy('period_start')->get();
        foreach ($payments as $payment) {
            $available = $payment->syp_minor - (int) $payment->getAttribute('allocations_sum_amount_minor');
            foreach ($invoices as $invoice) {
                if ($available <= 0) {
                    break;
                }
                $outstanding = $invoice->total_minor - $this->records->allocated($invoice->id);
                $amount = min($available, $outstanding);
                if ($amount <= 0) {
                    continue;
                }
                PaymentAllocation::query()->create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount_minor' => $amount]);
                AuditEvent::record($actor, 'payment.allocated', $payment, ['invoice_id' => $invoice->id, 'amount_minor' => $amount]);
                $available -= $amount;
            }
        }
    }
}
