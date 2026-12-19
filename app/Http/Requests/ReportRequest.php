<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ReportRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->input('type') === 'weekly_profit') {
            $from = $this->input('from', now()->startOfWeek(CarbonInterface::SUNDAY)->toDateString());
            $this->merge(['from' => $from]);
            if (Validator::make(['from' => $from], ['from' => ['required', 'date_format:Y-m-d']])->passes()) {
                $this->merge(['to' => CarbonImmutable::parse($from)->addDays(6)->toDateString()]);
            }
        }
        foreach (['customer_id', 'status', 'user_id'] as $field) {
            if ($this->input($field) === 'all') {
                $this->merge([$field => null]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::in(['invoices', 'invoices_by_customer', 'invoices_by_customer_period', 'invoices_by_period', 'collections', 'unpaid', 'statement', 'audit', 'profit', 'weekly_profit', 'top_customers'])],
            'customer_id' => ['exclude_if:type,invoices_by_period,profit,weekly_profit,top_customers', 'required_if:type,statement,invoices_by_customer,invoices_by_customer_period', 'nullable', 'integer', 'exists:customers,id'],
            'from' => ['exclude_if:type,invoices_by_customer', 'required_if:type,invoices_by_customer_period,invoices_by_period,profit,weekly_profit,top_customers', 'nullable', 'date_format:Y-m-d'],
            'to' => ['exclude_if:type,invoices_by_customer', 'required_if:type,invoices_by_customer_period,invoices_by_period,profit,weekly_profit,top_customers', 'nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')],
            'page' => ['nullable', 'integer', 'min:1'],
            'profit_page' => ['nullable', 'integer', 'min:1'],
            'cash_page' => ['nullable', 'integer', 'min:1'],
            'status' => ['exclude_if:type,unpaid,statement,collections,audit,profit,weekly_profit,top_customers', 'nullable', Rule::in(['draft', 'issued', 'void'])],
            'action' => ['exclude_unless:type,audit', 'nullable', 'string', 'max:100'],
            'user_id' => ['exclude_unless:type,audit', 'nullable', 'integer', 'exists:users,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'customer_id.required_if' => __('ui.Select a customer for this report.'),
            'from.required_if' => __('ui.Enter a start date for this report.'),
            'to.required_if' => __('ui.Enter an end date for this report.'),
        ];
    }
}
