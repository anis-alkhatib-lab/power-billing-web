<?php

namespace App\Models;

use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * @property int $id
 * @property int $customer_id
 * @property string $number
 * @property string $currency
 * @property int $amount_minor
 * @property int $syp_minor
 * @property string|null $exchange_rate
 * @property string $received_on
 * @property string|null $notes
 * @property string $request_key
 * @property Customer $customer
 * @property PaymentReversal|null $reversal
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasOne<PaymentReversal, $this> */
    public function reversal(): HasOne
    {
        return $this->hasOne(PaymentReversal::class);
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Payments are immutable.');
        });
        static::deleting(function (): never {
            throw new LogicException('Reverse payments instead of deleting them.');
        });
    }
}
