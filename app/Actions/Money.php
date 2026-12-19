<?php

namespace App\Actions;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class Money
{
    public static function minor(string|BigDecimal $amount): int
    {
        return BigDecimal::of($amount)->multipliedBy(100)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    public static function decimal(int $minor): string
    {
        return (string) BigDecimal::of($minor)->dividedBy(100, 2);
    }
}
