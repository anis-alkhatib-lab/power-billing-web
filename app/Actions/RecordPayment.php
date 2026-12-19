<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\Payment;
use App\Models\User;
use App\Repositories\BillingRepository;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPayment
{
    public function __construct(private BillingRepository $records, private AllocateCredit $allocate) {}

    /** @param array{customer_id: int, currency: string, amount: string, exchange_rate: string|null, received_on: string, notes: string|null, request_key: string} $data */
    public function handle(User $actor, array $data): Payment
    {
        return DB::transaction(function () use ($actor, $data): Payment {
            $this->records->lockCustomer($data['customer_id']);
            $minor = Money::minor($data['amount']);
            $rate = $data['currency'] === 'USD' ? (string) BigDecimal::of($data['exchange_rate'])->toScale(6) : null;
            $syp = $rate === null ? $minor : Money::minor(BigDecimal::of($data['amount'])->multipliedBy($rate));
            if ($syp <= 0 || $syp > 99999999999999) {
                throw ValidationException::withMessages(['amount' => __('ui.The converted payment is outside the supported amount range.')]);
            }
            $existing = Payment::query()->where('request_key', $data['request_key'])->first();
            if ($existing !== null) {
                if ($existing->customer_id !== $data['customer_id'] || $existing->amount_minor !== $minor || $existing->currency !== $data['currency'] || $existing->exchange_rate !== $rate || $existing->received_on !== $data['received_on'] || $existing->notes !== $data['notes']) {
                    throw ValidationException::withMessages(['amount' => __('ui.This payment submission was already used. Reload the form.')]);
                }

                return $existing;
            }
            BusinessSetting::query()->whereKey(1)->increment('next_receipt_number');
            $settings = BusinessSetting::current();
            $payment = new Payment;
            $payment->customer_id = $data['customer_id'];
            $payment->number = $settings->receipt_prefix.'-'.str_pad((string) ($settings->next_receipt_number - 1), 6, '0', STR_PAD_LEFT);
            $payment->currency = $data['currency'];
            $payment->amount_minor = $minor;
            $payment->syp_minor = $syp;
            $payment->exchange_rate = $rate;
            $payment->received_on = $data['received_on'];
            $payment->notes = $data['notes'];
            $payment->request_key = $data['request_key'];
            $payment->save();
            AuditEvent::record($actor, 'payment.recorded', $payment, ['number' => $payment->number, 'syp_minor' => $syp]);
            $this->allocate->handle($actor, $payment->customer_id);

            return $payment;
        }, 3);
    }
}
