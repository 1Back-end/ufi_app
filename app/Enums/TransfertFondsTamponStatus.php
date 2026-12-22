<?php

namespace App\Enums;

enum TransfertFondsTamponStatus: string
{
    case PENDING = 'pending';
    case VALIDATED = 'validated';
    case CANCELLED = 'cancelled';
    case FAILED = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::PENDING   => 'Transfert en attente',
            self::VALIDATED => 'Transfert validé',
            self::CANCELLED => 'Transfert annulé',
            self::FAILED    => 'Transfert échoué',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::PENDING   => '#f59e0b', // ambre
            self::VALIDATED => '#16a34a', // vert
            self::CANCELLED => '#64748b', // gris ardoise
            self::FAILED    => '#dc2626', // rouge
        };
    }
}
