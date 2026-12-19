<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\Invoice;
use App\Models\User;
use App\Repositories\BillingRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReplaceInvoice
{
    public function __construct(private BillingRepository $records, private InvoiceCalculator $calculator, private IssueInvoice $issue) {}

    public function handle(User $actor, Invoice $invoice, string $reading, string $reason): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice, $reading, $reason): Invoice {
            $this->records->lockCustomer($invoice->customer_id);
            $invoice = Invoice::query()->findOrFail($invoice->id);
            if ($invoice->status !== 'issued' || $this->records->latestIssued($invoice->customer_id)?->id !== $invoice->id) {
                throw ValidationException::withMessages(['invoice' => __('ui.Only the latest issued invoice can be replaced.')]);
            }
            if ($this->records->allocated($invoice->id) > 0) {
                throw ValidationException::withMessages(['invoice' => __('ui.Reverse allocated payments before replacing this invoice.')]);
            }
            $old = $invoice->calculation;
            $calculation = $this->calculator->calculate($old['previous_reading'], $reading, $old['amperes'], $old['energy_rate'], $old['ampere_rate'], $old['discount_type'], $old['discount_value']);
            $replacement = new Invoice;
            foreach (['customer_id', 'tariff_id', 'period', 'billing_cycle', 'period_start', 'period_end', 'reading_on', 'customer_snapshot'] as $field) {
                $replacement->setAttribute($field, $invoice->getAttribute($field));
            }
            $invoice->status = 'void';
            $invoice->active_period = null;
            $invoice->voided_at = now()->toDateTimeString();
            $invoice->void_reason = $reason;
            $invoice->save();
            $replacement->active_period = $invoice->period;
            $replacement->status = 'draft';
            $replacement->replaces_invoice_id = $invoice->id;
            $replacement->calculation = $calculation;
            $replacement->total_minor = $calculation['total_minor'];
            $replacement->save();
            $this->issue->assignNumber($actor, $replacement);
            AuditEvent::record($actor, 'invoice.voided', $invoice, ['replacement_id' => $replacement->id], $reason);

            return $replacement;
        }, 3);
    }
}
