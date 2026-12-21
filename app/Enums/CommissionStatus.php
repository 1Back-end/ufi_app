<?php

namespace App\Enums;

enum CommissionStatus: string
{
    case AVAILABLE = 'available';
    case PENDING = 'pending';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::AVAILABLE => 'Disponible',
            self::PENDING => 'En attente',
            self::CANCELLED => 'Annulée',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::AVAILABLE => 'bg-success',
            self::PENDING => 'bg-warning text-dark',
            self::CANCELLED => 'bg-danger',
        };
    }
}
