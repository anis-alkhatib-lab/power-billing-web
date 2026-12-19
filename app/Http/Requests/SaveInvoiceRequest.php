<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice instanceof Invoice ? ($this->user()?->can('update', $invoice) ?? false) : ($this->user()?->can('create', Invoice::class) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::dataRules();
    }

    /** @return array<string, mixed> */
    public static function dataRules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'billing_cycle' => ['required', Rule::in(['weekly', 'monthly'])],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'reading_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:period_start', 'before_or_equal:period_end'],
            'current_reading' => ['required', 'string', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/'],
        ];
    }

    /** @return array{customer_id: int, billing_cycle: string, period_start: string, period_end: string, reading_on: string, current_reading: string} */
    public function billingData(): array
    {
        return ['customer_id' => $this->integer('customer_id'), 'billing_cycle' => $this->string('billing_cycle')->toString(), 'period_start' => $this->string('period_start')->toString(), 'period_end' => $this->string('period_end')->toString(), 'reading_on' => $this->string('reading_on')->toString(), 'current_reading' => $this->string('current_reading')->toString()];
    }
}
