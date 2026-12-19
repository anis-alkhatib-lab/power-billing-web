<?php

namespace App\Actions;

/**
 * @phpstan-type DetailTable array{title: string, columns: array<string, string>, rows: array<int, array<string, mixed>>, totals: array<string, int>, formulas: array<string, string>}
 */
class BuildReportTables
{
    /**
     * @param  array<string, mixed>  $filters
     * @param  array{columns: array<string, string>, rows: array<int, array<string, mixed>>, totals: array<string, int>, sourceRows?: array<string, array<int, array<string, mixed>>>}  $report
     * @return array<string, DetailTable>
     */
    public function handle(array $filters, array $report): array
    {
        $type = $filters['type'] ?? 'invoices';
        if (in_array($type, ['profit', 'weekly_profit'], true)) {
            $common = ['date' => 'Transaction date', 'type' => 'Record type', 'number' => 'Document number', 'party' => 'Customer / staff'];
            $profit = $this->table($type === 'weekly_profit' ? 'Weekly profit' : 'Profit', [...$common, 'billing_cycle' => 'Billing cycle', 'period_start' => 'Period start', 'period_end' => 'Period end', 'reason' => 'Reason', 'issued_minor' => 'Invoice revenue', 'incurred_expenses_minor' => 'Expenses incurred', 'overall_profit_minor' => 'Profit'], $this->sorted($report['sourceRows']['profit'] ?? []), ['Invoice revenue' => 'formula.Invoice revenue', 'Expenses incurred' => 'formula.Expenses incurred', 'Profit' => 'formula.Profit', ...($type === 'weekly_profit' ? ['Weeks' => 'formula.Weeks'] : ['Months' => 'formula.Months'])]);
            $cash = $this->table($type === 'weekly_profit' ? 'Weekly cash movement' : 'Cash movement', [...$common, 'reason' => 'Reason', 'currency' => 'Currency', 'original_amount' => 'Original payment amount', 'exchange_rate' => 'SYP per 1 USD', 'received_minor' => 'Payments received', 'paid_expenses_minor' => 'Expenses reimbursed', 'net_cash_minor' => 'Net cash movement'], $this->sorted($report['sourceRows']['cash'] ?? []), ['Payments received' => 'formula.Payments received', 'Expenses reimbursed' => 'formula.Expenses reimbursed', 'Net cash movement' => 'formula.Net cash movement']);

            return ['profit' => $profit, 'cash' => $cash];
        }
        if ($type === 'top_customers') {
            $ranks = [];
            foreach ($report['rows'] as $customer) {
                $ranks[$customer['customer_id']] = $customer;
            }
            $rows = [];
            foreach ($report['sourceRows']['profit'] ?? [] as $invoice) {
                if ($invoice['kind'] !== 'invoice' || ! isset($ranks[$invoice['customer_id']])) {
                    continue;
                }
                $customer = $ranks[$invoice['customer_id']];
                $rows[] = ['rank' => $customer['rank'], 'code' => $customer['code'], 'customer' => $customer['customer'], 'number' => $invoice['number'], 'billing_cycle' => $invoice['billing_cycle'], 'period_start' => $invoice['period_start'], 'period_end' => $invoice['period_end'], 'issued_minor' => $invoice['issued_minor']];
            }
            usort($rows, fn (array $a, array $b): int => [$a['rank'], $a['period_end'], $a['number']] <=> [$b['rank'], $b['period_end'], $b['number']]);

            return ['records' => $this->table('Invoices for ranked customers', ['rank' => 'Rank', 'code' => 'Customer code', 'customer' => 'Customer', 'number' => 'Invoice number', 'billing_cycle' => 'Billing cycle', 'period_start' => 'Period start', 'period_end' => 'Period end', 'issued_minor' => 'Invoice revenue'], $rows, ['Invoice revenue' => 'formula.Invoice revenue', 'Customers in ranking' => 'formula.Customers in ranking', 'Issued invoice count' => 'formula.Invoice count'])];
        }

        $columns = $report['columns'];
        $rows = $report['rows'];
        if ($type === 'statement') {
            array_unshift($rows, ['date' => $filters['from'] ?? null, 'number' => null, 'action' => __('ui.Opening balance'), 'debit_minor' => 0, 'credit_minor' => 0, 'balance_minor' => $report['totals']['Opening balance'], 'is_opening' => true]);
            $table = $this->table('Statement transactions', $columns, $rows, ['Opening balance' => 'formula.Opening balance', 'Debit' => 'formula.Debit', 'Credit' => 'formula.Credit', 'Closing balance' => 'formula.Closing balance', 'Transactions' => 'formula.Transactions']);
            // A running balance is a position, not an additive amount.
            $table['totals']['balance_minor'] = $report['totals']['Closing balance'];

            return ['records' => $table];
        }
        if ($type === 'audit') {
            return ['records' => $this->table('Audit records', $columns, $rows, ['Audit events' => 'formula.Audit events'])];
        }
        if ($type === 'collections') {
            foreach ($rows as &$row) {
                $row['reversed_minor'] = $row['syp_minor'] - $row['net_minor'];
            }
            unset($row);
            $columns = [...array_slice($columns, 0, 7, true), 'reversed_minor' => 'Reversed receipt amounts', ...array_slice($columns, 7, null, true)];

            return ['records' => $this->table('Collection records', $columns, $rows, ['Gross receipts' => 'formula.Gross receipts', 'Reversed receipt amounts' => 'formula.Reversed receipt amounts', 'Payments received' => 'formula.Payments received', 'Receipts' => 'formula.Receipts', 'Recorded receipts' => 'formula.Recorded receipts', 'Reversed receipts' => 'formula.Reversed receipts'])];
        }

        return ['records' => $this->table('Invoice records', $columns, $rows, ['Invoice revenue' => 'formula.Invoice revenue', 'Outstanding invoice balance' => 'formula.Outstanding invoice balance', 'Invoice count' => 'formula.Invoice count', 'Issued invoice count' => 'formula.Issued invoice count', 'Cancelled invoice count' => 'formula.Cancelled invoice count', 'Draft invoice count' => 'formula.Draft invoice count', 'Cancelled invoice amount' => 'formula.Cancelled invoice amount', 'Draft invoice amount' => 'formula.Draft invoice amount'])];
    }

    /**
     * @param  array<string, string>  $columns
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, string>  $formulas
     * @return DetailTable
     */
    private function table(string $title, array $columns, array $rows, array $formulas): array
    {
        $totals = [];
        foreach ($columns as $key => $label) {
            if (str_ends_with($key, '_minor')) {
                $totals[$key] = (int) array_sum(array_column($rows, $key));
            }
        }

        return ['title' => $title, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'formulas' => $formulas];
    }

    /** @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function sorted(array $rows): array
    {
        usort($rows, fn (array $a, array $b): int => [$a['date'], $a['kind'], $a['source_id']] <=> [$b['date'], $b['kind'], $b['source_id']]);

        return $rows;
    }
}
