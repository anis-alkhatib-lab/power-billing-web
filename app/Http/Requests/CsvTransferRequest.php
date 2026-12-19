<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CsvTransferRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $model = $this->input('type') === 'invoices' ? Invoice::class : Customer::class;

        return $this->user()?->can($this->isMethod('POST') ? 'create' : 'viewAny', $model) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['customers', 'invoices'])],
            ...($this->isMethod('POST') ? [
                'csv_file' => [$this->filled('token') && ! $this->routeIs('csv-transfer.preview') ? 'nullable' : 'required', 'file', 'extensions:csv', 'mimes:csv,txt', 'max:5120'],
                'token' => ['nullable', 'uuid'],
                'confirm_import' => [$this->routeIs('csv-transfer.preview') ? 'nullable' : 'accepted'],
            ] : []),
        ];
    }
}
