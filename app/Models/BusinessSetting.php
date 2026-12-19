<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $company_name
 * @property string|null $company_address
 * @property string|null $company_phone
 * @property string $billing_language
 * @property string $timezone
 * @property string $currency
 * @property string $exchange_policy
 * @property string $invoice_prefix
 * @property string $receipt_prefix
 * @property int $next_invoice_number
 * @property int $next_receipt_number
 * @property int $next_customer_number
 * @property int $due_days
 */
#[Fillable(['company_name', 'company_address', 'company_phone', 'billing_language', 'timezone', 'currency', 'exchange_policy', 'invoice_prefix', 'receipt_prefix', 'due_days'])]
class BusinessSetting extends Model
{
    public static function current(): self
    {
        return self::query()->findOrFail(1);
    }
}
