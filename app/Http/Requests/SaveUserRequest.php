<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SaveUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-settings') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => mb_strtolower(trim($this->input('username')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $target = $this->route('user');

        return ['name' => ['required', 'string', 'max:255'], 'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users')->ignore($target instanceof User ? $target->id : null)], 'role' => ['required', Rule::enum(UserRole::class)], 'is_active' => ['required', 'boolean'], 'password' => [$target instanceof User ? 'nullable' : 'required', 'confirmed', Password::min(12)], 'current_password' => ['required', 'current_password']];
    }
}
