<?php

namespace App\Http\Requests;

use App\Models\StaffExpense;
use Illuminate\Foundation\Http\FormRequest;

class SaveStaffExpenseRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', StaffExpense::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['bail', 'required', 'string', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:2000'],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'request_key' => ['required', 'uuid'],
        ];
    }

    /** @return array{amount: string, reason: string, spent_on: string, request_key: string} */
    public function expenseData(): array
    {
        return [
            'amount' => $this->validated('amount'),
            'reason' => $this->validated('reason'),
            'spent_on' => $this->validated('spent_on'),
            'request_key' => $this->validated('request_key'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['spent_on' => __('ui.Date')];
    }
}
