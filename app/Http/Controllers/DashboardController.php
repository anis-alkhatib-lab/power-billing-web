<?php

namespace App\Http\Controllers;

use App\Actions\BuildProfitReport;
use App\Actions\BuildReport;
use App\Http\Requests\DashboardRequest;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StaffExpense;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(DashboardRequest $request, BuildReport $reports, BuildProfitReport $profits): Response
    {
        $data = DB::transaction(function () use ($request, $reports, $profits): array {
            $issued = (int) Invoice::query()->where('status', 'issued')->sum('total_minor');
            $received = (int) Payment::query()->whereDoesntHave('reversal')->sum('syp_minor');
            $allocated = (int) PaymentAllocation::query()->whereHas('invoice', fn ($query) => $query->where('status', 'issued'))->whereHas('payment', fn ($q) => $q->whereDoesntHave('reversal'))->sum('amount_minor');
            $dates = $request->safe()->only(['from', 'to']);
            $charges = $reports->handle([...$dates, 'type' => 'invoices']);
            $collections = $reports->handle([...$dates, 'type' => 'collections']);

            $profit = $profits->handle($dates, true);
            $weekStart = CarbonImmutable::parse($request->validated('week_start'));
            $weekDates = ['from' => $weekStart->toDateString(), 'to' => $weekStart->addDays(6)->toDateString()];
            $weekCharges = $reports->handle([...$weekDates, 'type' => 'invoices']);
            $weekProfit = $profits->handle($weekDates);
            $weekly = [...$weekDates, 'stats' => ['newCustomers' => $this->newCustomers($weekDates), 'issuedMinor' => $weekProfit['totals']['Invoice revenue'], 'receivedMinor' => $weekProfit['totals']['Payments received'], 'incurredExpensesMinor' => $weekProfit['totals']['Expenses incurred'], 'paidExpensesMinor' => $weekProfit['totals']['Expenses reimbursed'], 'overallProfitMinor' => $weekProfit['totals']['Profit'], 'netCashMinor' => $weekProfit['totals']['Net cash movement']], 'invoiceSummary' => $weekCharges['invoiceSummary']];

            return ['stats' => ['customers' => Customer::query()->where('status', 'active')->count(), 'newCustomers' => $this->newCustomers($dates), 'drafts' => Invoice::query()->where('status', 'draft')->count(), 'issuedMinor' => $charges['totals']['Invoice revenue'], 'receivedMinor' => $collections['totals']['Payments received'], 'outstandingMinor' => $issued - $allocated, 'creditMinor' => $received - $allocated, 'staffExpensesMinor' => (int) StaffExpense::query()->whereNull('paid_at')->sum('amount_minor'), 'incurredExpensesMinor' => $profit['totals']['Expenses incurred'], 'paidExpensesMinor' => $profit['totals']['Expenses reimbursed'], 'overallProfitMinor' => $profit['totals']['Profit'], 'netCashMinor' => $profit['totals']['Net cash movement']], 'invoiceSummary' => $charges['invoiceSummary'], 'chartPeriods' => $profit['chartPeriods'], 'topCustomers' => array_slice($profit['customers'], 0, 10), 'weekly' => $weekly];
        });

        $backupStatus = null;
        if ($request->user()->can('manage-settings')) {
            $latest = AuditEvent::query()->where('action', 'backup.created')->latest('id')->first()?->created_at;
            $backupStatus = ['lastCreatedAt' => $latest?->toIso8601String(), 'overdue' => $latest === null || $latest->lt(now()->subDays(7))];
        }

        return Inertia::render('dashboard', [...$data, 'filters' => $request->safe()->only(['from', 'to']), 'currentWeekStart' => now()->startOfWeek(CarbonInterface::SUNDAY)->toDateString(), 'backupStatus' => $backupStatus]);
    }

    /** @param array<string, mixed> $dates */
    private function newCustomers(array $dates): int
    {
        $query = Customer::query();
        if (! empty($dates['from'])) {
            $query->whereDate('created_at', '>=', $dates['from']);
        }
        if (! empty($dates['to'])) {
            $query->whereDate('created_at', '<=', $dates['to']);
        }

        return $query->count();
    }
}
