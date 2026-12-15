<?php

namespace App\Enums;

enum AssureurType: string
{
    case MAIN = 'main';
    case SECONDARY = 'secondary';

    public function label(): string
    {
        return match ($this) {
            self::MAIN => 'Assureur principal',
            self::SECONDARY => 'Assureur auxiliaire',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
