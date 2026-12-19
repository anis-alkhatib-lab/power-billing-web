<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBusinessSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-settings') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['company_name' => ['required', 'string', 'max:255'], 'company_address' => ['nullable', 'string', 'max:255'], 'company_phone' => ['nullable', 'string', 'max:50'], 'billing_language' => ['required', Rule::in(['ar', 'en', 'bilingual'])], 'timezone' => ['required', 'timezone'], 'currency' => ['required', Rule::in(['SYP'])], 'exchange_policy' => ['required', Rule::in(['explicit'])], 'invoice_prefix' => ['required', 'string', 'regex:/^[A-Z0-9-]{1,15}$/'], 'receipt_prefix' => ['required', 'string', 'regex:/^[A-Z0-9-]{1,15}$/'], 'due_days' => ['required', 'integer', 'min:0', 'max:365']];
    }
}
