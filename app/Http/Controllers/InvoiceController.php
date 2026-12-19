<?php

namespace App\Http\Controllers;

use App\Actions\CancelInvoice;
use App\Actions\InvoiceCalculator;
use App\Actions\IssueInvoice;
use App\Actions\ReplaceInvoice;
use App\Actions\SaveInvoice;
use App\Http\Requests\CancelInvoiceRequest;
use App\Http\Requests\InvoiceIndexRequest;
use App\Http\Requests\ReplaceInvoiceRequest;
use App\Http\Requests\SaveInvoiceRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Repositories\BillingRepository;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function index(InvoiceIndexRequest $request, BillingRepository $records): Response
    {
        $query = Invoice::query()->with('customer:id,name,code');
        foreach (['customer_id', 'billing_cycle', 'status'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->input($field));
            }
        }
        $records->withinBillingPeriod($query, $request->validated());

        $summary = [];
        foreach (['issued', 'void', 'draft'] as $status) {
            $summary[$status] = ['count' => 0, 'total_minor' => 0];
        }
        foreach ((clone $query)->withoutEagerLoads()->select('status')->selectRaw('COUNT(*) as invoice_count, SUM(total_minor) as invoice_total')->groupBy('status')->get() as $group) {
            $summary[$group->status] = ['count' => (int) $group->getAttribute('invoice_count'), 'total_minor' => (int) $group->getAttribute('invoice_total')];
        }

        return Inertia::render('invoices/index', ['invoices' => $query->latest('id')->paginate(Pagination::PER_PAGE)->withQueryString(), 'invoiceSummary' => $summary, 'filters' => $request->validated(), 'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'code'])]);
    }

    public function create(Request $request, BillingRepository $records): Response
    {
        Gate::authorize('create', Invoice::class);

        $customers = Customer::query()->where('status', 'active')->orderBy('name')->get();
        $selected = $request->filled('customer_id') ? $customers->firstWhere('id', $request->integer('customer_id')) : $customers->first();
        abort_if($request->filled('customer_id') && $selected === null, 404);
        $earliest = $selected ? max($selected->service_started_on, $selected->opening_reading_on) : now()->toDateString();
        $previous = $selected ? $records->latestIssued($selected->id) : null;
        if ($previous) {
            $earliest = max($earliest, Carbon::parse($previous->period_end)->addDay()->toDateString());
        }

        return Inertia::render('invoices/form', ['invoice' => null, 'customerId' => $selected->id ?? 0, 'lastReading' => $previous?->calculation['current_reading'] ?? $selected?->opening_reading, 'customers' => $customers->map(fn (Customer $customer): array => $customer->only(['id', 'name', 'code', 'phone'])), 'defaults' => ['weeklyStart' => max($earliest, now()->subDays(6)->toDateString()), 'monthlyStart' => max($earliest, now()->startOfMonth()->toDateString()), 'end' => max($earliest, now()->toDateString())]]);
    }

    public function store(SaveInvoiceRequest $request, SaveInvoice $save): RedirectResponse
    {
        return to_route('invoices.show', $save->handle($request->user(), $request->billingData()));
    }

    public function show(Invoice $invoice, BillingRepository $records): Response
    {
        return Inertia::render('invoices/show', ['invoice' => $invoice->load('customer:id,name,code'), 'allocatedMinor' => $records->allocated($invoice->id)]);
    }

    public function edit(Invoice $invoice): Response
    {
        Gate::authorize('update', $invoice);

        return Inertia::render('invoices/form', ['invoice' => $invoice, 'customerId' => $invoice->customer_id, 'customers' => Customer::query()->whereKey($invoice->customer_id)->get(['id', 'name', 'code', 'phone']), 'defaults' => ['weeklyStart' => $invoice->period_start, 'monthlyStart' => $invoice->period_start, 'end' => $invoice->period_end]]);
    }

    public function update(SaveInvoiceRequest $request, Invoice $invoice, SaveInvoice $save): RedirectResponse
    {
        return to_route('invoices.show', $save->handle($request->user(), $request->billingData(), $invoice));
    }

    public function issue(Request $request, Invoice $invoice, IssueInvoice $issue): RedirectResponse
    {
        Gate::authorize('issue', $invoice);
        $issue->handle($request->user(), $invoice);

        return back();
    }

    public function replace(ReplaceInvoiceRequest $request, Invoice $invoice, ReplaceInvoice $replace): RedirectResponse
    {
        return to_route('invoices.show', $replace->handle($request->user(), $invoice, $request->string('current_reading')->toString(), $request->string('reason')->toString()));
    }

    public function previewReplacement(ReplaceInvoiceRequest $request, Invoice $invoice, InvoiceCalculator $calculator): JsonResponse
    {
        $saved = $invoice->calculation;
        $calculation = $calculator->calculate($saved['previous_reading'], $request->string('current_reading')->toString(), $saved['amperes'], $saved['energy_rate'], $saved['ampere_rate'], $saved['discount_type'], $saved['discount_value']);

        return response()->json(['total_minor' => $calculation['total_minor']]);
    }

    public function cancel(CancelInvoiceRequest $request, Invoice $invoice, CancelInvoice $cancel): RedirectResponse
    {
        $cancel->handle($request->user(), $invoice, $request->string('reason')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.Invoice cancelled.')]);

        return to_route('invoices.show', $invoice);
    }
}
