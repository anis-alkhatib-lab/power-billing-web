<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** @property int $id */
#[Fillable(['payment_id', 'user_id', 'reason'])]
class PaymentReversal extends Model
{
    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Reversals are immutable.');
        });
        static::deleting(function (): never {
            throw new LogicException('Reversals must be retained.');
        });
    }
}
