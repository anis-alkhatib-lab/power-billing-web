<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveUser
{
    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, ?User $target = null): User
    {
        return DB::transaction(function () use ($actor, $data, $target): User {
            BusinessSetting::query()->whereKey(1)->update(['updated_at' => now()]);
            $target = $target === null ? new User : User::query()->findOrFail($target->id);
            if ($target->exists && $target->role === UserRole::Owner && $target->is_active && ($data['role'] !== 'owner' || ! $data['is_active']) && User::query()->where('role', 'owner')->where('is_active', true)->count() <= 1) {
                throw ValidationException::withMessages(['role' => __('ui.At least one active Owner must remain.')]);
            }
            $before = $target->only(['name', 'username', 'role', 'is_active']);
            $target->name = $data['name'];
            $target->username = $data['username'];
            $target->role = UserRole::from($data['role']);
            $target->is_active = (bool) $data['is_active'];
            if (! $target->exists) {
                $target->locale = $actor->locale;
            }
            if (! empty($data['password'])) {
                $target->password = $data['password'];
                $target->remember_token = Str::random(60);
            }
            $target->save();
            if (! $target->is_active || ! empty($data['password'])) {
                DB::table('sessions')->where('user_id', $target->id)->delete();
            }
            AuditEvent::record($actor, 'user.saved', $target, ['before' => $before, 'after' => $target->only(['name', 'username', 'role', 'is_active']), 'password_reset' => ! empty($data['password'])]);

            return $target;
        }, 3);
    }
}
