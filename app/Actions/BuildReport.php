<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Repositories\BillingRepository;

/** @phpstan-import-type DetailTable from BuildReportTables */
class BuildReport
{
    public function __construct(private BuildProfitReport $profit, private BillingRepository $records, private BuildReportTables $tables) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{columns: array<string, string>, rows: array<int, array<string, mixed>>, totals: array<string, int>, counts: array<string, int>, notes: array<int, string>, invoiceSummary: array<string, array{count: int, total_minor: int}>|null, tables: array<string, DetailTable>}
     */
    public function handle(array $filters, bool $includeDetails = false): array
    {
        $report = $this->build($filters, $includeDetails);
        $notes = match ($filters['type'] ?? 'invoices') {
            'invoices', 'invoices_by_customer', 'invoices_by_customer_period', 'invoices_by_period' => ['invoiceScope.Register'],
            'unpaid' => ['invoiceScope.Unpaid'],
            'statement' => ['invoiceScope.Statement'],
            'collections' => ['invoiceScope.Collections'],
            'profit', 'weekly_profit', 'top_customers' => ['invoiceScope.Profit'],
            default => [],
        };

        $type = $filters['type'] ?? 'invoices';
        $countLabel = match ($type) {
            'collections' => 'Receipts',
            'statement' => 'Transactions',
            'audit' => 'Audit events',
            'profit' => 'Months',
            'weekly_profit' => 'Weeks',
            'top_customers' => 'Customers in ranking',
            default => 'Invoice count',
        };
        $counts = [$countLabel => count($report['rows'])];
        if ($type === 'top_customers') {
            $counts['Issued invoice count'] = array_sum(array_column($report['rows'], 'invoice_count'));
        }
        if ($type === 'collections') {
            $counts['Recorded receipts'] = count(array_filter($report['rows'], fn (array $row): bool => $row['payment_status'] === 'recorded'));
            $counts['Reversed receipts'] = count($report['rows']) - $counts['Recorded receipts'];
        }

        $tables = $includeDetails ? $this->tables->handle($filters, $report) : [];
        unset($report['sourceRows']);

        return [...$report, 'counts' => $counts, 'notes' => $notes, 'invoiceSummary' => $report['invoiceSummary'] ?? null, 'tables' => $tables];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{columns: array<string, string>, rows: array<int, array<string, mixed>>, totals: array<string, int>, invoiceSummary?: array<string, array{count: int, total_minor: int}>, sourceRows?: array<string, array<int, array<string, mixed>>>}
     */
    private function build(array $filters, bool $includeDetails): array
    {
        $type = $filters['type'] ?? 'invoices';
        if (in_array($type, ['profit', 'weekly_profit', 'top_customers'], true)) {
            $profit = $this->profit->handle($filters, false, $includeDetails);
            if ($type === 'weekly_profit') {
                $row = ['date' => $filters['from'], 'period_end' => $filters['to']];
                foreach ($profit['columns'] as $key => $label) {
                    if ($key !== 'date') {
                        $row[$key] = array_sum(array_column($profit['rows'], $key));
                    }
                }

                return ['columns' => ['date' => 'Week start', 'period_end' => 'Week end', ...array_diff_key($profit['columns'], ['date' => true])], 'rows' => [$row], 'totals' => $profit['totals'], 'sourceRows' => $profit['details']];
            }
            if ($type === 'top_customers') {
                $rows = [];
                foreach ($profit['customers'] as $index => $customer) {
                    $rows[] = [...$customer, 'rank' => $index + 1];
                }

                return ['columns' => ['rank' => 'Rank', 'code' => 'Customer code', 'customer' => 'Customer', 'invoice_count' => 'Issued invoice count', 'revenue_minor' => 'Invoice revenue'], 'rows' => $rows, 'totals' => ['Invoice revenue' => array_sum(array_column($rows, 'revenue_minor'))], 'sourceRows' => $profit['details']];
            }

            return ['columns' => $profit['columns'], 'rows' => $profit['rows'], 'totals' => $profit['totals'], 'sourceRows' => $profit['details']];
        }
        if ($type === 'statement') {
            return $this->statement($filters);
        }
        if ($type === 'audit') {
            return $this->audit($filters);
        }
        $rows = [];
        if ($type === 'collections') {
            $query = Payment::query()->with(['customer:id,name,code', 'reversal'])->orderBy('received_on')->orderBy('id');
            if (! empty($filters['customer_id'])) {
                $query->where('customer_id', $filters['customer_id']);
            }
            if (! empty($filters['from'])) {
                $query->where('received_on', '>=', $filters['from']);
            }
            if (! empty($filters['to'])) {
                $query->where('received_on', '<=', $filters['to']);
            }
            foreach ($query->get() as $payment) {
                $rows[] = ['date' => $payment->received_on, 'number' => $payment->number, 'customer' => $payment->customer->name, 'currency' => $payment->currency, 'original_amount' => Money::decimal($payment->amount_minor), 'exchange_rate' => $payment->exchange_rate, 'syp_minor' => $payment->syp_minor, 'net_minor' => $payment->reversal ? 0 : $payment->syp_minor, 'status' => $payment->reversal ? __('ui.Reversed') : __('ui.Recorded'), 'payment_status' => $payment->reversal ? 'reversed' : 'recorded'];
            }

            $gross = array_sum(array_column($rows, 'syp_minor'));
            $net = array_sum(array_column($rows, 'net_minor'));

            return ['columns' => ['date' => 'Receipt date', 'number' => 'Receipt number', 'customer' => 'Customer', 'currency' => 'Currency', 'original_amount' => 'Original payment amount', 'exchange_rate' => 'SYP per 1 USD', 'syp_minor' => 'Payment amount (SYP)', 'net_minor' => 'Payments received', 'status' => 'Status'], 'rows' => $rows, 'totals' => ['Gross receipts' => $gross, 'Reversed receipt amounts' => $gross - $net, 'Payments received' => $net]];
        }
        $query = Invoice::query()->withSum(['allocations' => fn ($query) => $query->whereHas('payment', fn ($query) => $query->whereDoesntHave('reversal'))], 'amount_minor')->orderBy('period_start')->orderBy('id');
        if ($type !== 'unpaid' && ! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }
        $this->records->withinBillingPeriod($query, $filters);
        $issuedTotal = 0;
        $summary = [];
        foreach (['issued', 'void', 'draft'] as $status) {
            $summary[$status] = ['count' => 0, 'total_minor' => 0];
        }
        foreach ($query->get() as $invoice) {
            $allocated = $invoice->status === 'issued' ? (int) $invoice->getAttribute('allocations_sum_amount_minor') : 0;
            $outstanding = $invoice->status === 'issued' ? $invoice->total_minor - $allocated : 0;
            if ($type === 'unpaid' && $outstanding <= 0) {
                continue;
            }
            if ($invoice->status === 'issued') {
                $issuedTotal += $invoice->total_minor;
            }
            $summary[$invoice->status] = ['count' => ($summary[$invoice->status]['count'] ?? 0) + 1, 'total_minor' => ($summary[$invoice->status]['total_minor'] ?? 0) + $invoice->total_minor];
            $rows[] = ['date' => $invoice->reading_on, 'number' => $invoice->number ?? __('ui.'.($invoice->status === 'void' ? 'Cancelled draft' : 'Draft')).' #'.$invoice->id, 'customer' => $invoice->customer_snapshot['name'], 'billing_cycle' => __('ui.'.$invoice->billing_cycle), 'period_start' => $invoice->period_start, 'period_end' => $invoice->period_end, 'status' => __('ui.'.$invoice->status), 'invoice_status' => $invoice->status, 'total_minor' => $invoice->total_minor, 'payable_minor' => $invoice->status === 'issued' ? $invoice->total_minor : 0, 'allocated_minor' => $allocated, 'outstanding_minor' => $outstanding];
        }

        return ['columns' => ['date' => 'Reading date', 'number' => 'Invoice number', 'customer' => 'Customer', 'billing_cycle' => 'Billing cycle', 'period_start' => 'Period start', 'period_end' => 'Period end', 'status' => 'Status', 'total_minor' => 'Invoice amount', 'payable_minor' => 'Invoice revenue', 'allocated_minor' => 'Allocated invoice payments', 'outstanding_minor' => 'Outstanding invoice balance'], 'rows' => $rows, 'totals' => ['Invoice revenue' => $issuedTotal, 'Outstanding invoice balance' => array_sum(array_column($rows, 'outstanding_minor'))], 'invoiceSummary' => $summary];
    }

    /** @param array<string, mixed> $filters
     * @return array{columns: array<string, string>, rows: array<int, array<string, mixed>>, totals: array<string, int>}
     */
    private function statement(array $filters): array
    {
        $entries = [];
        foreach (Invoice::query()->where('customer_id', $filters['customer_id'])->whereNotNull('issued_at')->get() as $invoice) {
            $entries[] = ['date' => substr($invoice->issued_at ?? '', 0, 10), 'number' => $invoice->number, 'action' => __('ui.invoice.issued'), 'debit_minor' => $invoice->total_minor, 'credit_minor' => 0, 'sort' => '1-'.$invoice->id];
            if ($invoice->voided_at) {
                $entries[] = ['date' => substr($invoice->voided_at, 0, 10), 'number' => $invoice->number, 'action' => __('ui.invoice.voided'), 'debit_minor' => 0, 'credit_minor' => $invoice->total_minor, 'sort' => '2-'.$invoice->id];
            }
        }
        foreach (Payment::query()->where('customer_id', $filters['customer_id'])->with('reversal')->get() as $payment) {
            $entries[] = ['date' => $payment->received_on, 'number' => $payment->number, 'action' => __('ui.payment.recorded'), 'debit_minor' => 0, 'credit_minor' => $payment->syp_minor, 'sort' => '3-'.$payment->id];
            if ($payment->reversal) {
                $entries[] = ['date' => $payment->reversal->created_at->toDateString(), 'number' => $payment->number, 'action' => __('ui.payment.reversed'), 'debit_minor' => $payment->syp_minor, 'credit_minor' => 0, 'sort' => '4-'.$payment->id];
            }
        }
        usort($entries, fn (array $a, array $b): int => [$a['date'], $a['sort']] <=> [$b['date'], $b['sort']]);
        $balance = 0;
        $opening = 0;
        $rows = [];
        foreach ($entries as $entry) {
            if (! empty($filters['to']) && $entry['date'] > $filters['to']) {
                continue;
            }
            $balance += $entry['debit_minor'] - $entry['credit_minor'];
            if (! empty($filters['from']) && $entry['date'] < $filters['from']) {
                $opening = $balance;

                continue;
            }
            unset($entry['sort']);
            $rows[] = [...$entry, 'balance_minor' => $balance];
        }

        return ['columns' => ['date' => 'Transaction date', 'number' => 'Document number', 'action' => 'Action', 'debit_minor' => 'Debit', 'credit_minor' => 'Credit', 'balance_minor' => 'Running balance'], 'rows' => $rows, 'totals' => ['Opening balance' => $opening, 'Debit' => array_sum(array_column($rows, 'debit_minor')), 'Credit' => array_sum(array_column($rows, 'credit_minor')), 'Closing balance' => $balance]];
    }

    /** @param array<string, mixed> $filters
     * @return array{columns: array<string, string>, rows: array<int, array<string, mixed>>, totals: array<string, int>}
     */
    private function audit(array $filters): array
    {
        $query = AuditEvent::query()->orderByDesc('id');
        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }
        if (! empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }
        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (! empty($filters['customer_id'])) {
            $id = $filters['customer_id'];
            $query->where(fn ($query) => $query->where(fn ($q) => $q->where('record_type', Customer::class)->where('record_id', $id))
                ->orWhere(fn ($q) => $q->where('record_type', Invoice::class)->whereIn('record_id', Invoice::query()->where('customer_id', $id)->select('id')))
                ->orWhere(fn ($q) => $q->where('record_type', Payment::class)->whereIn('record_id', Payment::query()->where('customer_id', $id)->select('id'))));
        }
        $rows = [];
        foreach ($query->get() as $event) {
            $rows[] = ['date' => $event->created_at->toDateTimeString(), 'actor' => $event->actor_name, 'action' => __('ui.'.$event->action), 'record' => class_basename($event->record_type).' #'.$event->record_id, 'result' => __('ui.'.$event->result), 'reason' => $event->reason, 'details' => json_encode($event->details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
        }

        return ['columns' => ['date' => 'Event date', 'actor' => 'User', 'action' => 'Action', 'record' => 'Record', 'result' => 'Result', 'reason' => 'Reason', 'details' => 'Details'], 'rows' => $rows, 'totals' => []];
    }
}
