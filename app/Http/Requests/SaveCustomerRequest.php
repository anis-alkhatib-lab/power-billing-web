<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer
            ? ($this->user()?->can('update', $customer) ?? false)
            : ($this->user()?->can('create', Customer::class) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $customer = $this->route('customer');
        $requireDates = ! ($customer instanceof Customer) || ($customer->service_started_on !== null && $customer->opening_reading_on !== null);

        return self::dataRules($this->all(), $requireDates);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function dataRules(array $data, bool $requireDates = true): array
    {
        $decimal = ['bail', 'required', 'string', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/'];

        return [
            'code' => ['prohibited'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(['household', 'commercial'])],
            'address' => ['required', 'string', 'max:2000'],
            'amperes' => [...$decimal, 'numeric', 'gt:0'],
            'energy_rate' => ['nullable', 'string', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/'],
            'ampere_rate' => ['nullable', 'string', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/'],
            'discount_type' => ['required', Rule::in(['none', 'fixed', 'percentage'])],
            'discount_value' => [...$decimal, 'decimal:0,2', 'numeric', ($data['discount_type'] ?? '') === 'percentage' ? 'max:100' : (($data['discount_type'] ?? '') === 'none' ? 'max:0' : 'max:999999999')],
            'service_started_on' => [$requireDates ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'opening_reading' => $decimal,
            'opening_reading_on' => [$requireDates ? 'required' : 'nullable', 'date_format:Y-m-d', Rule::when(! empty($data['service_started_on']), 'after_or_equal:service_started_on')],
            'phone' => ['nullable', 'string', 'max:50'],
            'area' => ['nullable', 'string', 'max:255'],
            'meter_reference' => ['nullable', 'string', 'max:255'],
            'shop_name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.prohibited' => __('ui.Customer codes are assigned automatically and cannot be edited.')];
    }
}
