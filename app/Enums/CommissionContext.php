<?php

namespace App\Enums;

enum CommissionContext: string
{
    case STANDARD = 'standard';
    case SPECIAL_PATIENT = 'special_patient';

    public static function fromSpecial(bool $isSpecial): self
    {
        return $isSpecial ? self::SPECIAL_PATIENT : self::STANDARD;
    }

    public function label(): string
    {
        return match ($this) {
            self::STANDARD => 'Standard',
            self::SPECIAL_PATIENT => 'Patient spécial',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::STANDARD => 'bg-secondary',
            self::SPECIAL_PATIENT => 'bg-warning text-dark',
        };
    }
}
