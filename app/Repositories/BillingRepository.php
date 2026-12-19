<?php

namespace App\Repositories;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StaffExpense;
use App\Models\Tariff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class BillingRepository
{
    /** @param array<string, mixed> $filters
     * @return Collection<int, Invoice>
     */
    public function profitInvoices(array $filters, bool $includeDetails = false): Collection
    {
        return $this->withinBillingPeriod(Invoice::query()->where('status', 'issued')->with('customer:id,name,code'), $filters)
            ->orderBy('id')->get(['id', 'customer_id', 'period_end', 'total_minor', ...($includeDetails ? ['number', 'period_start', 'billing_cycle'] : [])]);
    }

    /** @param Builder<Invoice> $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Invoice>
     */
    public function withinBillingPeriod(Builder $query, array $filters): Builder
    {
        if (! empty($filters['from'])) {
            $query->where('period_end', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->where('period_end', '<=', $filters['to']);
        }

        return $query;
    }

    /** @param array<string, mixed> $filters
     * @return Collection<int, Payment>
     */
    public function profitPayments(array $filters, bool $includeDetails = false): Collection
    {
        return $this->withinDates(Payment::query()->whereDoesntHave('reversal')->when($includeDetails, fn ($query) => $query->with('customer:id,name,code')), 'received_on', $filters)
            ->orderBy('id')->get(['id', 'received_on', 'syp_minor', ...($includeDetails ? ['number', 'customer_id', 'currency', 'amount_minor', 'exchange_rate'] : [])]);
    }

    /** @param array<string, mixed> $filters
     * @return Collection<int, StaffExpense>
     */
    public function profitExpenses(array $filters, bool $paid = false, bool $includeDetails = false): Collection
    {
        $query = StaffExpense::query()->when($includeDetails, fn ($query) => $query->with('user:id,name'));
        if ($paid) {
            $query->whereNotNull('paid_at');
        }

        return $this->withinDates($query, $paid ? 'paid_at' : 'spent_on', $filters)->orderBy('id')->get(['id', 'amount_minor', 'spent_on', 'paid_at', ...($includeDetails ? ['user_id', 'reason'] : [])]);
    }

    /** @template TModel of \Illuminate\Database\Eloquent\Model
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<TModel>
     */
    private function withinDates(Builder $query, string $column, array $filters): Builder
    {
        if (! empty($filters['from'])) {
            $query->whereDate($column, '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate($column, '<=', $filters['to']);
        }

        return $query;
    }

    /** Acquire a write lock before reading financial state, including on SQLite. Call only inside a transaction. */
    public function lockCustomer(int $id): Customer
    {
        Customer::query()->whereKey($id)->increment('billing_version');

        return Customer::query()->findOrFail($id);
    }

    public function latestIssued(int $customerId): ?Invoice
    {
        return Invoice::query()->where('customer_id', $customerId)->where('status', 'issued')->orderByDesc('period_end')->first();
    }

    public function tariff(string $periodStart): Tariff
    {
        $tariff = Tariff::query()->where('effective_on', '<=', $periodStart)->orderByDesc('effective_on')->first();
        if ($tariff === null) {
            throw ValidationException::withMessages(['period_start' => __('ui.Set an effective tariff before billing this period.')]);
        }

        return $tariff;
    }

    /** @return array<string, mixed> */
    public function customerSnapshot(Customer $customer): array
    {
        return $customer->only(['code', 'name', 'category', 'address', 'phone', 'area', 'meter_reference', 'shop_name', 'amperes', 'discount_type', 'discount_value']);
    }

    public function allocated(int $invoiceId): int
    {
        return (int) PaymentAllocation::query()->where('invoice_id', $invoiceId)->whereHas('invoice', fn ($query) => $query->where('status', 'issued'))->whereHas('payment', fn ($query) => $query->whereDoesntHave('reversal'))->sum('amount_minor');
    }

    public function balance(int $customerId): int
    {
        return (int) Invoice::query()->where('customer_id', $customerId)->where('status', 'issued')->sum('total_minor')
            - (int) Payment::query()->where('customer_id', $customerId)->whereDoesntHave('reversal')->sum('syp_minor');
    }

    public function outstanding(): int
    {
        return (int) Invoice::query()->where('status', 'issued')->sum('total_minor')
            - (int) PaymentAllocation::query()->whereHas('invoice', fn ($query) => $query->where('status', 'issued'))->whereHas('payment', fn ($query) => $query->whereDoesntHave('reversal'))->sum('amount_minor');
    }
}
