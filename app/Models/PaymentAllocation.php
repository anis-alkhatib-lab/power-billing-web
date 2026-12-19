<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** @property int $amount_minor */
#[Fillable(['payment_id', 'invoice_id', 'amount_minor'])]
class PaymentAllocation extends Model
{
    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Allocations are immutable.');
        });
        static::deleting(function (): never {
            throw new LogicException('Allocations must be retained.');
        });
    }
}
