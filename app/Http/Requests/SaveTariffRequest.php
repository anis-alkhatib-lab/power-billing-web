<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveTariffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-settings') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['effective_on' => ['required', 'date_format:Y-m-d', 'unique:tariffs,effective_on'], 'energy_rate' => ['required', 'string', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/'], 'ampere_rate' => ['required', 'string', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/']];
    }
}
