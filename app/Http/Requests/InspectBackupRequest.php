<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InspectBackupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-settings') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['backup' => ['required', 'file', 'max:256000', 'extensions:zip']];
    }
}
