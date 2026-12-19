<?php

namespace App\Actions;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

class InvoiceCalculator
{
    private const int MINIMUM_TOTAL_MINOR = 75000;

    /** @return array{previous_reading: string, current_reading: string, consumption: string, amperes: string, energy_rate: string, ampere_rate: string, discount_type: string, discount_value: string, energy_minor: int, subscription_minor: int, discount_minor: int, total_minor: int} */
    public function calculate(string $previous, string $current, string $amperes, string $energyRate, string $ampereRate, string $discountType, string $discountValue): array
    {
        $consumption = BigDecimal::of($current)->minus($previous);
        if ($consumption->isNegative()) {
            throw ValidationException::withMessages(['current_reading' => __('ui.The reading cannot be lower than the previous reading.')]);
        }
        $energy = Money::minor($consumption->multipliedBy($energyRate));
        $subscription = Money::minor(BigDecimal::of($amperes)->multipliedBy($ampereRate));
        $subtotal = $energy + $subscription;
        if ($subtotal > 99999999999999) {
            throw ValidationException::withMessages(['current_reading' => __('ui.The invoice exceeds the supported amount limit.')]);
        }
        $discount = match ($discountType) {
            'fixed' => Money::minor($discountValue),
            'percentage' => BigDecimal::of($subtotal)->multipliedBy($discountValue)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt(),
            default => 0,
        };
        if ($discount > $subtotal) {
            throw ValidationException::withMessages(['current_reading' => __('ui.The discount exceeds the invoice charges.')]);
        }

        return [
            'previous_reading' => (string) BigDecimal::of($previous)->toScale(3),
            'current_reading' => (string) BigDecimal::of($current)->toScale(3),
            'consumption' => (string) $consumption->toScale(3),
            'amperes' => (string) BigDecimal::of($amperes)->toScale(3),
            'energy_rate' => (string) BigDecimal::of($energyRate)->toScale(2),
            'ampere_rate' => (string) BigDecimal::of($ampereRate)->toScale(2),
            'discount_type' => $discountType,
            'discount_value' => (string) BigDecimal::of($discountValue)->toScale(2),
            'energy_minor' => $energy, 'subscription_minor' => $subscription,
            'discount_minor' => $discount, 'total_minor' => max(self::MINIMUM_TOTAL_MINOR, $subtotal - $discount),
        ];
    }
}
