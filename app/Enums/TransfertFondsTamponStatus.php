<?php

namespace App\Enums;

enum TransfertFondsTamponStatus: string
{
    case PENDING = 'pending';
    case VALIDATED = 'validated';
    case CANCELLED = 'cancelled';
    case FAILED = 'failed';
    case REJECTED = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::PENDING   => 'Transfert en attente',
            self::VALIDATED => 'Transfert validé',
            self::CANCELLED => 'Transfert annulé',
            self::FAILED    => 'Transfert échoué',
            self::REJECTED  => 'Transfert rejeté',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::PENDING   => '#f59e0b',
            self::VALIDATED => '#16a34a',
            self::CANCELLED => '#64748b',
            self::FAILED    => '#dc2626',
            self::REJECTED  => '#ea580c', 
        };
    }
}
