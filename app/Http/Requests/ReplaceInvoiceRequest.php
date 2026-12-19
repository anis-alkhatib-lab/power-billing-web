<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReplaceInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('replace', $this->route('invoice')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['current_reading' => ['required', 'string', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/'], 'reason' => ['required', 'string', 'max:2000']];
    }
}
