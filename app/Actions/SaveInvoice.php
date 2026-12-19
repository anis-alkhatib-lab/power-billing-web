<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\Invoice;
use App\Models\User;
use App\Repositories\BillingRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveInvoice
{
    public function __construct(private BillingRepository $records, private InvoiceCalculator $calculator) {}

    /** @param array{customer_id: int|string, billing_cycle: string, period_start: string, period_end: string, reading_on: string, current_reading: string} $data */
    public function handle(User $actor, array $data, ?Invoice $invoice = null): Invoice
    {
        return DB::transaction(function () use ($actor, $data, $invoice): Invoice {
            $customer = $this->records->lockCustomer((int) $data['customer_id']);
            $invoice = $invoice === null ? new Invoice : Invoice::query()->findOrFail($invoice->id);
            if ($invoice->exists && ($invoice->status !== 'draft' || $invoice->customer_id !== $customer->id)) {
                throw ValidationException::withMessages(['invoice' => __('ui.Only drafts can be edited.')]);
            }
            if ($customer->status !== 'active') {
                throw ValidationException::withMessages(['customer_id' => __('ui.This customer is inactive.')]);
            }
            if (Invoice::query()->where('customer_id', $customer->id)->whereIn('status', ['draft', 'issued'])->where('period_start', '<=', $data['period_end'])->where('period_end', '>=', $data['period_start'])->when($invoice->exists, fn ($query) => $query->whereKeyNot($invoice->id))->exists()) {
                throw ValidationException::withMessages(['period_start' => __('ui.An active invoice overlaps this billing period.')]);
            }
            $previous = $this->records->latestIssued($customer->id);
            $previousDate = $previous->reading_on ?? $customer->opening_reading_on;
            if (($previous && $previous->period_end >= $data['period_start']) || ($customer->service_started_on !== null && $data['period_start'] < $customer->service_started_on) || ($customer->opening_reading_on !== null && $data['period_start'] < $customer->opening_reading_on) || ($previousDate !== null && $data['reading_on'] < $previousDate)) {
                throw ValidationException::withMessages(['period_start' => __('ui.Bill periods in chronological order after service starts and the opening reading.')]);
            }
            $tariff = $this->records->tariff($data['period_start']);
            $calculation = $this->calculator->calculate($previous?->calculation['current_reading'] ?? $customer->opening_reading, $data['current_reading'], $customer->amperes, $customer->energy_rate ?? $tariff->energy_rate, $customer->ampere_rate ?? $tariff->ampere_rate, $customer->discount_type, $customer->discount_value);
            $invoice->customer_id = $customer->id;
            $invoice->tariff_id = $tariff->id;
            $invoice->billing_cycle = $data['billing_cycle'];
            $invoice->period_start = $data['period_start'];
            $invoice->period_end = $data['period_end'];
            $invoice->period = $data['period_start'].'/'.$data['period_end'];
            $invoice->active_period = $invoice->period;
            $invoice->reading_on = $data['reading_on'];
            $invoice->status = 'draft';
            $invoice->calculation = $calculation;
            $invoice->total_minor = $calculation['total_minor'];
            $invoice->customer_snapshot = $this->records->customerSnapshot($customer);
            $invoice->save();
            AuditEvent::record($actor, 'invoice.draft_saved', $invoice);

            return $invoice;
        }, 3);
    }
}
