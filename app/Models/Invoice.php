<?php

namespace App\Models;

use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property int $id
 * @property int $customer_id
 * @property int $tariff_id
 * @property string $period
 * @property string $billing_cycle
 * @property string $period_start
 * @property string $period_end
 * @property string|null $active_period
 * @property string $reading_on
 * @property string $status
 * @property string|null $number
 * @property string|null $issued_at
 * @property string|null $due_on
 * @property string|null $voided_at
 * @property string|null $void_reason
 * @property int|null $replaces_invoice_id
 * @property int $total_minor
 * @property array<string, mixed> $calculation
 * @property array<string, mixed> $customer_snapshot
 * @property array<string, mixed>|null $company_snapshot
 * @property Customer $customer
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['calculation' => 'array', 'customer_snapshot' => 'array', 'company_snapshot' => 'array', 'total_minor' => 'integer'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    protected static function booted(): void
    {
        static::updating(function (self $invoice): void {
            if ($invoice->getOriginal('status') === 'draft') {
                return;
            }
            $allowed = ['status', 'active_period', 'voided_at', 'void_reason', 'updated_at'];
            if ($invoice->getOriginal('status') !== 'issued' || $invoice->status !== 'void' || ! $invoice->void_reason || array_diff(array_keys($invoice->getDirty()), $allowed) !== []) {
                throw new LogicException('Issued invoices are immutable.');
            }
        });
        static::deleting(function (): never {
            throw new LogicException('Invoices must be retained.');
        });
    }
}
