<?php

namespace App\Models;

use Database\Factories\StaffExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property int $user_id
 * @property int $amount_minor
 * @property string $reason
 * @property string $spent_on
 * @property string $request_key
 * @property string|null $paid_at
 * @property int|null $paid_by
 */
#[Fillable(['user_id', 'amount_minor', 'reason', 'spent_on', 'request_key'])]
class StaffExpense extends Model
{
    /** @use HasFactory<StaffExpenseFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Staff expense records are immutable.');
        });
        static::deleting(function (): never {
            throw new LogicException('Staff expense records must be retained.');
        });
    }
}
