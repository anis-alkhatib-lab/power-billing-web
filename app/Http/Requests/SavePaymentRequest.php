<?php

namespace App\Http\Requests;

use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Payment::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['customer_id' => ['required', 'integer', 'exists:customers,id'], 'currency' => ['required', Rule::in(['SYP', 'USD'])], 'amount' => ['required', 'string', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/', 'numeric', 'gt:0'], 'exchange_rate' => ['exclude_unless:currency,USD', 'required', 'string', 'regex:/^\d{1,6}(?:\.\d{1,6})?$/', 'numeric', 'gt:0'], 'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'notes' => ['nullable', 'string', 'max:2000'], 'request_key' => ['required', 'uuid']];
    }

    /** @return array{customer_id: int, currency: string, amount: string, exchange_rate: string|null, received_on: string, notes: string|null, request_key: string} */
    public function paymentData(): array
    {
        return ['customer_id' => $this->integer('customer_id'), 'currency' => $this->string('currency')->toString(), 'amount' => $this->string('amount')->toString(), 'exchange_rate' => $this->input('currency') === 'USD' ? $this->string('exchange_rate')->toString() : null, 'received_on' => $this->string('received_on')->toString(), 'notes' => $this->filled('notes') ? $this->string('notes')->toString() : null, 'request_key' => $this->string('request_key')->toString()];
    }
}
