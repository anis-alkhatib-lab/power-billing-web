<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $user_id
 * @property string $actor_name
 * @property string $action
 * @property string $record_type
 * @property int $record_id
 * @property string $result
 * @property string|null $reason
 * @property array<string, mixed> $details
 */
#[Fillable(['user_id', 'actor_name', 'action', 'record_type', 'record_id', 'result', 'reason', 'details', 'created_at'])]
class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Audit events cannot be changed.');
        });
        static::deleting(function (): never {
            throw new LogicException('Audit events cannot be deleted.');
        });
    }

    /** @param array<string, mixed> $details */
    public static function record(User $actor, string $action, Model $record, array $details = [], ?string $reason = null): self
    {
        return self::query()->create([
            'user_id' => $actor->id,
            'actor_name' => $actor->name,
            'action' => $action,
            'record_type' => $record->getMorphClass(),
            'record_id' => $record->getKey(),
            'result' => 'success',
            'reason' => $reason,
            'details' => $details,
        ]);
    }
}
