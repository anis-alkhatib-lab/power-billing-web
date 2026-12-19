<?php

namespace App\Http\Controllers;

use App\Actions\PayStaffExpenses;
use App\Actions\RecordStaffExpense;
use App\Http\Requests\SaveStaffExpenseRequest;
use App\Models\StaffExpense;
use App\Support\Pagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class StaffExpenseController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', StaffExpense::class);

        return Inertia::render('staff-expenses', [
            'expenses' => StaffExpense::query()->with(['user:id,name', 'payer:id,name'])->latest('id')->paginate(Pagination::PER_PAGE)->withQueryString(),
            'outstandingMinor' => (int) StaffExpense::query()->whereNull('paid_at')->sum('amount_minor'),
            'requestKey' => (string) Str::uuid(),
            'today' => now()->toDateString(),
        ]);
    }

    public function store(SaveStaffExpenseRequest $request, RecordStaffExpense $record): RedirectResponse
    {
        $record->handle($request->user(), $request->expenseData());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.Staff expense saved.')]);

        return to_route('staff-expenses.index');
    }

    public function payAll(Request $request, PayStaffExpenses $pay): RedirectResponse
    {
        Gate::authorize('payAll', StaffExpense::class);
        $pay->handle($request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.All staff expenses paid.')]);

        return to_route('dashboard');
    }
}
