<?php

namespace App\Enums;

enum TransfertCaisseStatus: string
{
    case PENDING    = 'pending';
    case VALIDATED  = 'validated';
    case REJECTED   = 'rejected';
    case CANCELLED  = 'cancelled';
    case ARCHIVED   = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::PENDING   => 'Transfert en attente',
            self::VALIDATED => 'Transfert validé',
            self::REJECTED  => 'Transfert rejeté',
            self::CANCELLED => 'Transfert annulé',
            self::ARCHIVED  => 'Transfert archivé',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING   => 'badge-warning',
            self::VALIDATED => 'badge-success',
            self::REJECTED  => 'badge-danger',
            self::CANCELLED => 'badge-secondary',
            self::ARCHIVED  => 'badge-primary',
        };
    }

    public function isRevalidatable(): bool
    {
        return in_array($this, [self::REJECTED, self::CANCELLED], true);
    }

    /** @return string[] */
    public static function revalidatableValues(): array
    {
        return [
            self::REJECTED->value,
            self::CANCELLED->value,
        ];
    }

    /** @return string[] */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
    /** @return string[] */
    public static function activeOrArchivedValues(): array
    {
        return [
            self::PENDING->value,
            self::REJECTED->value,
            self::ARCHIVED->value,
        ];
    }
}
