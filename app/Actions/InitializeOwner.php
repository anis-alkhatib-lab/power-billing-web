<?php

namespace App\Actions;

use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class InitializeOwner
{
    /** @param array<string, mixed> $data */
    public function handle(array $data, string $locale): User
    {
        if (is_string($data['username'] ?? null)) {
            $data['username'] = mb_strtolower(trim($data['username']));
        }
        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9_.-]+$/'],
            'password' => ['required', 'string', app()->isProduction() ? Password::defaults() : Password::min(12), 'confirmed'],
        ])->validate();

        return DB::transaction(function () use ($validated, $locale): User {
            /** The fixed primary key serializes concurrent initialization attempts. */
            $claimed = DB::table('application_initializations')->insertOrIgnore([
                'id' => 1,
                'completed_at' => now(),
            ]);
            abort_unless($claimed === 1 && ! User::query()->exists(), 403);

            $user = new User($validated);
            $user->role = UserRole::Owner;
            $user->locale = $locale;
            $user->is_active = true;
            $user->save();

            return $user;
        });
    }
}
