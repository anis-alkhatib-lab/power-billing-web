<?php

namespace App\Http\Controllers;

use App\Actions\SaveCustomer;
use App\Http\Requests\CustomerIndexRequest;
use App\Http\Requests\SaveCustomerRequest;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Invoice;
use App\Repositories\BillingRepository;
use App\Support\Pagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(CustomerIndexRequest $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $status = $request->string('status')->toString();
        $customers = Customer::query()
            ->when($search !== '', fn ($query) => $query->whereAny(['code', 'name', 'phone', 'area', 'meter_reference'], 'like', '%'.$search.'%'))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy('name')->orderBy('id')->paginate(Pagination::PER_PAGE)->withQueryString();

        return Inertia::render('customers/index', [
            'customers' => $customers,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Customer::class);

        return Inertia::render('customers/form', ['customer' => null]);
    }

    public function store(SaveCustomerRequest $request, SaveCustomer $save): RedirectResponse
    {
        $customer = $save->handle($request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.Customer saved.')]);

        return to_route('customers.show', $customer);
    }

    public function show(Customer $customer, BillingRepository $records): Response
    {
        Gate::authorize('view', $customer);

        return Inertia::render('customers/show', [
            'customer' => $customer,
            'balanceMinor' => $records->balance($customer->id),
            'invoices' => Invoice::query()->where('customer_id', $customer->id)->latest('period_end')->latest('id')->paginate(Pagination::PER_PAGE, ['*'], 'invoices_page')->withQueryString(),
            'history' => AuditEvent::query()->where('record_type', $customer->getMorphClass())->where('record_id', $customer->id)->latest('id')->paginate(Pagination::PER_PAGE)->withQueryString(),
        ]);
    }

    public function edit(Customer $customer): Response
    {
        Gate::authorize('update', $customer);

        return Inertia::render('customers/form', ['customer' => $customer]);
    }

    public function update(SaveCustomerRequest $request, Customer $customer, SaveCustomer $save): RedirectResponse
    {
        $save->handle($request->user(), $request->validated(), $customer);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.Customer saved.')]);

        return to_route('customers.show', $customer);
    }
}
