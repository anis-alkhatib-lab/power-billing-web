<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\Payment;
use App\Models\PaymentReversal;
use App\Models\User;
use App\Repositories\BillingRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReversePayment
{
    public function __construct(private BillingRepository $records, private AllocateCredit $allocate) {}

    public function handle(User $actor, Payment $payment, string $reason): void
    {
        DB::transaction(function () use ($actor, $payment, $reason): void {
            $this->records->lockCustomer($payment->customer_id);
            if ($payment->reversal()->exists()) {
                throw ValidationException::withMessages(['payment' => __('ui.This payment has already been reversed.')]);
            }
            PaymentReversal::query()->create(['payment_id' => $payment->id, 'user_id' => $actor->id, 'reason' => $reason]);
            AuditEvent::record($actor, 'payment.reversed', $payment, ['syp_minor' => $payment->syp_minor], $reason);
            $this->allocate->handle($actor, $payment->customer_id);
        }, 3);
    }
}
