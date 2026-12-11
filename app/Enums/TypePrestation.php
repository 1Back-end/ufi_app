<?php

namespace App\Enums;

use Illuminate\Support\Facades\Log;

enum TypePrestation: int
{
    case ACTES = 1;
    case CONSULTATIONS = 2;
    case SOINS = 3;
    case PRODUITS = 4;
    case LABORATOIR = 5;
    case HOSPITALISATION = 6;
    case CAMPAGNE = 7;

    public static function toArray(): array
    {
        return [
            self::ACTES->value => 'Actes',
            self::CONSULTATIONS->value => 'Consultations',
            self::SOINS->value => 'Soins',
            self::PRODUITS->value => 'Produits',
            self::LABORATOIR->value => 'Examen de laboratoire',
            self::HOSPITALISATION->value => 'Hospitalisation',
            self::CAMPAGNE->value => 'Campagne',
        ];
    }

    public static function forCentre(?string $centreReference): array
    {
        $ref = strtoupper(trim($centreReference ?? ''));

        if (in_array($ref, ['GTLABO', 'AM_TSG'])) {
            return [
                self::LABORATOIR->value => 'Examen de laboratoire',
                self::CAMPAGNE->value => 'Campagne',
            ];
        }
        return [
            self::ACTES->value => 'Actes',
            self::CONSULTATIONS->value => 'Consultations',
            self::HOSPITALISATION->value => 'Hospitalisation',
        ];
    }

    public static function label($value): string
    {
        return match ($value) {
            self::ACTES => 'Actes',
            self::CONSULTATIONS => 'Consultations',
            self::SOINS => 'Soins',
            self::PRODUITS => 'Produits',
            self::LABORATOIR => 'Laboratoire',
            self::HOSPITALISATION => 'Hospitalisation',
            self::CAMPAGNE => 'Campagne',
            default => 'Inconnu',
        };
    }

    public static function relationPivot($value): ?string
    {
        return match ($value) {
            self::ACTES => 'actes',
            self::CONSULTATIONS => 'consultations',
            self::SOINS => 'soins',
            self::LABORATOIR => 'examens',
            self::PRODUITS => 'products',
            self::HOSPITALISATION => 'hospitalisations',
            self::CAMPAGNE => 'campagnes',
            default => 'Inconnu',
        };
    }
    public function tvaRate(): float
    {
        return 19.25;
    }

    public function irRate(): float
    {
        return match ($this) {
            self::LABORATOIR => 2.2,
            default => 5.5,
        };
    }


}
