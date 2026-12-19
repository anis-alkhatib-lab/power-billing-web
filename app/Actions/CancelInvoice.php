<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\Invoice;
use App\Models\User;
use App\Repositories\BillingRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelInvoice
{
    public function __construct(private BillingRepository $records, private AllocateCredit $allocate) {}

    public function handle(User $actor, Invoice $invoice, string $reason): void
    {
        DB::transaction(function () use ($actor, $invoice, $reason): void {
            $this->records->lockCustomer($invoice->customer_id);
            $invoice = Invoice::query()->findOrFail($invoice->id);
            if (! in_array($invoice->status, ['draft', 'issued'], true)) {
                throw ValidationException::withMessages(['invoice' => __('ui.This invoice is already cancelled.')]);
            }
            if ($invoice->status === 'issued' && $this->records->latestIssued($invoice->customer_id)?->id !== $invoice->id) {
                throw ValidationException::withMessages(['invoice' => __('ui.Only the latest issued invoice can be cancelled.')]);
            }
            $released = $this->records->allocated($invoice->id);
            $invoice->status = 'void';
            $invoice->active_period = null;
            $invoice->voided_at = now()->toDateTimeString();
            $invoice->void_reason = $reason;
            $invoice->save();
            AuditEvent::record($actor, 'invoice.cancelled', $invoice, ['number' => $invoice->number, 'total_minor' => $invoice->total_minor, 'released_minor' => $released], $reason);
            $this->allocate->handle($actor, $invoice->customer_id);
        }, 3);
    }
}
