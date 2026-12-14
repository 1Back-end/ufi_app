<?php

namespace App\Enums;

enum SessionElementStatus: string
{
    case NORMAL = 'normal';
    case ACCOMPT_REGLE = 'accompt_regle';
    case SOLDE_FACTURE_ANTERIEURE = 'solde_facture_anterieure';
    case ANNULE = 'annule';

    public function label(): string
    {
        return match ($this) {
            self::NORMAL => 'Encaissement normal',
            self::ACCOMPT_REGLE => 'Acompte réglé',
            self::SOLDE_FACTURE_ANTERIEURE => 'Solde facture antérieure',
            self::ANNULE => 'Annulé',
        };
    }

    public function isAccountOrPrior(): bool
    {
        return in_array($this, [
            self::ACCOMPT_REGLE,
            self::SOLDE_FACTURE_ANTERIEURE,
        ], true);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
