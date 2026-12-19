<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\Invoice;
use App\Models\User;
use App\Repositories\BillingRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IssueInvoice
{
    public function __construct(private BillingRepository $records, private SaveInvoice $save, private AllocateCredit $allocate) {}

    public function handle(User $actor, Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice): Invoice {
            $this->records->lockCustomer($invoice->customer_id);
            $invoice = Invoice::query()->findOrFail($invoice->id);
            if ($invoice->status !== 'draft') {
                throw ValidationException::withMessages(['invoice' => __('ui.Only drafts can be issued.')]);
            }
            $reviewed = [$invoice->calculation, $invoice->customer_snapshot, $invoice->tariff_id];
            $invoice = $this->save->handle($actor, ['customer_id' => $invoice->customer_id, 'billing_cycle' => $invoice->billing_cycle, 'period_start' => $invoice->period_start, 'period_end' => $invoice->period_end, 'reading_on' => $invoice->reading_on, 'current_reading' => $invoice->calculation['current_reading']], $invoice);
            if ($reviewed !== [$invoice->calculation, $invoice->customer_snapshot, $invoice->tariff_id]) {
                throw ValidationException::withMessages(['invoice' => __('ui.Billing details changed. Save and review the draft again.')]);
            }

            return $this->assignNumber($actor, $invoice);
        }, 3);
    }

    public function assignNumber(User $actor, Invoice $invoice): Invoice
    {
        BusinessSetting::query()->whereKey(1)->increment('next_invoice_number');
        $settings = BusinessSetting::current();
        $invoice->number = $settings->invoice_prefix.'-'.str_pad((string) ($settings->next_invoice_number - 1), 6, '0', STR_PAD_LEFT);
        $invoice->status = 'issued';
        $invoice->issued_at = now()->toDateTimeString();
        $invoice->due_on = now()->addDays($settings->due_days)->toDateString();
        $invoice->company_snapshot = $settings->only(['company_name', 'company_address', 'company_phone', 'currency']);
        $invoice->save();
        $this->allocate->handle($actor, $invoice->customer_id);
        AuditEvent::record($actor, 'invoice.issued', $invoice, ['number' => $invoice->number, 'total_minor' => $invoice->total_minor]);

        return $invoice;
    }
}
