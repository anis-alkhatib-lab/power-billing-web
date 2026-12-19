<?php

namespace App\Http\Controllers;

use App\Actions\PayOutstandingInvoices;
use App\Actions\RecordPayment;
use App\Actions\ReversePayment;
use App\Http\Requests\ReversePaymentRequest;
use App\Http\Requests\SavePaymentRequest;
use App\Models\Customer;
use App\Models\Payment;
use App\Repositories\BillingRepository;
use App\Support\Pagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function index(BillingRepository $records): Response
    {
        return Inertia::render('payments/index', ['payments' => Payment::query()->with(['customer:id,name,code', 'reversal'])->latest('id')->paginate(Pagination::PER_PAGE)->withQueryString(), 'outstandingMinor' => $records->outstanding()]);
    }

    public function payAll(Request $request, PayOutstandingInvoices $pay): RedirectResponse
    {
        Gate::authorize('create', Payment::class);
        $pay->handle($request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.All outstanding invoices paid.')]);

        return to_route('dashboard');
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Payment::class);

        return Inertia::render('payments/form', ['customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'code', 'phone']), 'customerId' => $request->integer('customer_id'), 'requestKey' => (string) Str::uuid()]);
    }

    public function store(SavePaymentRequest $request, RecordPayment $record): RedirectResponse
    {
        return to_route('payments.show', $record->handle($request->user(), $request->paymentData()));
    }

    public function show(Payment $payment): Response
    {
        $payment->load(['customer:id,name,code', 'reversal', 'allocations.invoice:id,number,status']);
        $allocated = (int) $payment->allocations()->whereHas('invoice', fn ($query) => $query->where('status', 'issued'))->sum('amount_minor');

        return Inertia::render('payments/show', ['payment' => $payment, 'availableCreditMinor' => $payment->reversal ? 0 : $payment->syp_minor - $allocated]);
    }

    public function reverse(ReversePaymentRequest $request, Payment $payment, ReversePayment $reverse): RedirectResponse
    {
        $reverse->handle($request->user(), $payment, $request->string('reason')->toString());

        return back();
    }
}
