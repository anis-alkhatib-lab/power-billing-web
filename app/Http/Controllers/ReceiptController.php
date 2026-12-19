<?php

namespace App\Http\Controllers;

use App\Actions\RenderReceipt;
use App\Http\Requests\ReceiptRequest;
use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ReceiptController extends Controller
{
    public function show(ReceiptRequest $request, Invoice $invoice, RenderReceipt $render): Response
    {
        abort_if($invoice->issued_at === null, 404);
        $language = $request->string('language', BusinessSetting::current()->billing_language)->toString();

        return Inertia::render('invoices/receipt', ['invoice' => $invoice, 'language' => $language, 'html' => $render->handle($invoice, $language)]);
    }

    public function store(ReceiptRequest $request, Invoice $invoice): RedirectResponse
    {
        abort_if($invoice->issued_at === null, 404);
        $language = $request->string('language', BusinessSetting::current()->billing_language)->toString();
        AuditEvent::record($request->user(), 'invoice.print_requested', $invoice, ['language' => $language]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.Print dialog requested.')]);

        return to_route('receipts.show', [$invoice, 'language' => $language]);
    }
}
