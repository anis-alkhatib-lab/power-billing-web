<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InvoiceIndexRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['customer_id', 'billing_cycle', 'status'] as $field) {
            if ($this->input($field) === 'all') {
                $this->merge([$field => null]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['customer_id' => ['nullable', 'integer', 'exists:customers,id'], 'billing_cycle' => ['nullable', Rule::in(['weekly', 'monthly'])], 'status' => ['nullable', Rule::in(['draft', 'issued', 'void'])], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')]];
    }
}
