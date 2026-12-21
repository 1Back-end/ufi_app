<?php

namespace App\Enums;

enum CommissionCalculationType: string
{
    case FIXED = 'fixed';
    case PERCENTAGE = 'percentage';

    public function label(): string
    {
        return match ($this) {
            self::FIXED => 'Valeur fixe',
            self::PERCENTAGE => 'Pourcentage',
        };
    }

    public function calculate(float $baseAmount, ?float $price, ?float $shareRate): float
    {
        return match ($this) {
            self::FIXED => min(max(0.0, (float) ($price ?? 0)), max(0.0, $baseAmount)),
            self::PERCENTAGE => round(max(0.0, $baseAmount) * ((float) ($shareRate ?? 0) / 100), 2),
        };
    }
}
