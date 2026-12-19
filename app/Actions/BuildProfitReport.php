<?php

namespace App\Actions;

use App\Repositories\BillingRepository;
use Carbon\CarbonImmutable;

class BuildProfitReport
{
    public function __construct(private BillingRepository $records) {}

    /** @param array<string, mixed> $filters
     * @return array{columns: array<string, string>, rows: array<int, array<string, mixed>>, totals: array<string, int>, customers: array<int, array<string, mixed>>, chartPeriods: array<string, array<int, array<string, mixed>>>, details: array<string, array<int, array<string, mixed>>>}
     */
    public function handle(array $filters, bool $includeCharts = false, bool $includeDetails = false): array
    {
        $days = [];
        $customers = [];
        $details = ['profit' => [], 'cash' => []];
        foreach ($this->records->profitInvoices($filters, $includeDetails) as $invoice) {
            $this->addToDay($days, $invoice->period_end, 'issued_minor', $invoice->total_minor);
            $customers[$invoice->customer_id] ??= ['customer_id' => $invoice->customer_id, 'code' => $invoice->customer->code, 'customer' => $invoice->customer->name, 'invoice_count' => 0, 'revenue_minor' => 0];
            $customers[$invoice->customer_id]['invoice_count']++;
            $customers[$invoice->customer_id]['revenue_minor'] += $invoice->total_minor;
            if ($includeDetails) {
                $details['profit'][] = ['kind' => 'invoice', 'source_id' => $invoice->id, 'customer_id' => $invoice->customer_id, 'code' => $invoice->customer->code, 'date' => $invoice->period_end, 'type' => __('ui.Invoice'), 'number' => $invoice->number ?? __('ui.Invoice').' #'.$invoice->id, 'party' => $invoice->customer->name, 'billing_cycle' => __('ui.'.$invoice->billing_cycle), 'period_start' => $invoice->period_start, 'period_end' => $invoice->period_end, 'reason' => '', 'issued_minor' => $invoice->total_minor, 'incurred_expenses_minor' => 0, 'overall_profit_minor' => $invoice->total_minor];
            }
        }
        foreach ($this->records->profitPayments($filters, $includeDetails) as $payment) {
            $this->addToDay($days, $payment->received_on, 'received_minor', $payment->syp_minor);
            if ($includeDetails) {
                $details['cash'][] = ['kind' => 'payment', 'source_id' => $payment->id, 'date' => $payment->received_on, 'type' => __('ui.Payment'), 'number' => $payment->number, 'party' => $payment->customer->name, 'reason' => '', 'currency' => $payment->currency, 'original_amount' => Money::decimal($payment->amount_minor), 'exchange_rate' => $payment->exchange_rate, 'received_minor' => $payment->syp_minor, 'paid_expenses_minor' => 0, 'net_cash_minor' => $payment->syp_minor];
            }
        }
        foreach ($this->records->profitExpenses($filters, false, $includeDetails) as $expense) {
            $this->addToDay($days, $expense->spent_on, 'incurred_expenses_minor', $expense->amount_minor);
            if ($includeDetails) {
                $details['profit'][] = ['kind' => 'expense', 'source_id' => $expense->id, 'date' => $expense->spent_on, 'type' => __('ui.Staff expense'), 'number' => __('ui.Expense').' #'.$expense->id, 'party' => $expense->user->name, 'billing_cycle' => null, 'period_start' => null, 'period_end' => null, 'reason' => $expense->reason, 'issued_minor' => 0, 'incurred_expenses_minor' => $expense->amount_minor, 'overall_profit_minor' => -$expense->amount_minor];
            }
        }
        foreach ($this->records->profitExpenses($filters, true, $includeDetails) as $expense) {
            $this->addToDay($days, $expense->paid_at ?? '', 'paid_expenses_minor', $expense->amount_minor);
            if ($includeDetails) {
                $details['cash'][] = ['kind' => 'reimbursement', 'source_id' => $expense->id, 'date' => $expense->paid_at, 'type' => __('ui.Expense reimbursement'), 'number' => __('ui.Expense').' #'.$expense->id, 'party' => $expense->user->name, 'reason' => $expense->reason, 'currency' => 'SYP', 'original_amount' => Money::decimal($expense->amount_minor), 'exchange_rate' => null, 'received_minor' => 0, 'paid_expenses_minor' => $expense->amount_minor, 'net_cash_minor' => -$expense->amount_minor];
            }
        }
        ksort($days);
        $months = [];
        foreach ($days as $day) {
            foreach (['issued_minor', 'incurred_expenses_minor', 'received_minor', 'paid_expenses_minor'] as $field) {
                $key = substr($day['date'], 0, 7).'-01';
                $months[$key] ??= [...$day, 'date' => $key, 'issued_minor' => 0, 'incurred_expenses_minor' => 0, 'received_minor' => 0, 'paid_expenses_minor' => 0];
                $months[$key][$field] += $day[$field];
            }
        }
        $rows = [];
        foreach ($months as $month) {
            $rows[] = [...$month, 'overall_profit_minor' => $month['issued_minor'] - $month['incurred_expenses_minor'], 'net_cash_minor' => $month['received_minor'] - $month['paid_expenses_minor']];
        }
        $customers = array_values(array_filter($customers, fn (array $customer): bool => $customer['revenue_minor'] > 0));
        usort($customers, fn (array $first, array $second): int => ($second['revenue_minor'] <=> $first['revenue_minor']) ?: ($first['customer_id'] <=> $second['customer_id']));

        return [
            'columns' => ['date' => 'Month', 'issued_minor' => 'Invoice revenue', 'incurred_expenses_minor' => 'Expenses incurred', 'overall_profit_minor' => 'Profit', 'received_minor' => 'Payments received', 'paid_expenses_minor' => 'Expenses reimbursed', 'net_cash_minor' => 'Net cash movement'],
            'rows' => $rows,
            'totals' => ['Invoice revenue' => array_sum(array_column($rows, 'issued_minor')), 'Expenses incurred' => array_sum(array_column($rows, 'incurred_expenses_minor')), 'Profit' => array_sum(array_column($rows, 'overall_profit_minor')), 'Payments received' => array_sum(array_column($rows, 'received_minor')), 'Expenses reimbursed' => array_sum(array_column($rows, 'paid_expenses_minor')), 'Net cash movement' => array_sum(array_column($rows, 'net_cash_minor'))],
            'customers' => array_slice($customers, 0, 20),
            'chartPeriods' => $includeCharts ? $this->chartPeriods($days, $filters) : [],
            'details' => $details,
        ];
    }

    /** @param array<string, array{date: string, issued_minor: int, incurred_expenses_minor: int, received_minor: int, paid_expenses_minor: int}> $days
     * @param  'issued_minor'|'incurred_expenses_minor'|'received_minor'|'paid_expenses_minor'  $field
     */
    private function addToDay(array &$days, string $date, string $field, int $amount): void
    {
        $day = substr($date, 0, 10);
        $days[$day] ??= ['date' => $day, 'issued_minor' => 0, 'incurred_expenses_minor' => 0, 'received_minor' => 0, 'paid_expenses_minor' => 0];
        $days[$day][$field] += $amount;
    }

    /** @param array<string, array{date: string, issued_minor: int, incurred_expenses_minor: int, received_minor: int, paid_expenses_minor: int}> $days
     * @param  array<string, mixed>  $filters
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function chartPeriods(array $days, array $filters): array
    {
        $first = $filters['from'] ?? array_key_first($days);
        $last = $filters['to'] ?? array_key_last($days);
        if (! $first || ! $last) {
            return ['daily' => [], 'weekly' => [], 'monthly' => []];
        }
        $from = CarbonImmutable::parse($first)->startOfDay();
        $to = CarbonImmutable::parse($last)->startOfDay();
        $charts = [];
        foreach (['daily', 'weekly', 'monthly'] as $view) {
            $grouped = [];
            for ($date = $from; $date->lte($to); $date = $date->addDay()) {
                $start = match ($view) {
                    'weekly' => $date->startOfWeek(CarbonImmutable::SUNDAY),
                    'monthly' => $date->startOfMonth(),
                    default => $date,
                };
                $key = $start->toDateString();
                $grouped[$key] ??= ['date' => $key, 'start_date' => $date->toDateString(), 'end_date' => $date->toDateString(), 'issued_minor' => 0, 'incurred_expenses_minor' => 0, 'received_minor' => 0, 'paid_expenses_minor' => 0];
                $grouped[$key]['end_date'] = $date->toDateString();
                foreach (['issued_minor', 'incurred_expenses_minor', 'received_minor', 'paid_expenses_minor'] as $field) {
                    $grouped[$key][$field] += $days[$date->toDateString()][$field] ?? 0;
                }
            }
            $charts[$view] = array_values(array_map(fn (array $period): array => [...$period, 'overall_profit_minor' => $period['issued_minor'] - $period['incurred_expenses_minor'], 'net_cash_minor' => $period['received_minor'] - $period['paid_expenses_minor']], $grouped));
        }

        return $charts;
    }
}
