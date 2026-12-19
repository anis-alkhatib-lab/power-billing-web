<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $category
 * @property string $address
 * @property string $amperes
 * @property string|null $energy_rate
 * @property string|null $ampere_rate
 * @property string $discount_type
 * @property string $discount_value
 * @property string|null $service_started_on
 * @property string $status
 * @property string $opening_reading
 * @property string|null $opening_reading_on
 * @property string|null $phone
 * @property string|null $area
 * @property string|null $meter_reference
 * @property string|null $shop_name
 * @property string|null $notes
 */
#[Fillable(['code', 'name', 'category', 'address', 'amperes', 'energy_rate', 'ampere_rate', 'discount_type', 'discount_value', 'service_started_on', 'status', 'opening_reading', 'opening_reading_on', 'phone', 'area', 'meter_reference', 'shop_name', 'notes'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;
}
