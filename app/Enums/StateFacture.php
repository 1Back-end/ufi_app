<?php

namespace App\Enums;


enum StateFacture: int
{
    case CREATE = 1;
    case IN_PROGRESS = 2;
    case PAID = 3;
    case CANCELLED = 4;
    case ASSURANCE = 5;
    case CLIENT = 6;
    case PENDING_CONFIRMATION = 7;
    case SETTLEMENT_PENDING = 8;
    case PARTIALLY_PAID = 9;

     public static function name(self $value): string
     {
         return match ($value) {
             self::CREATE => 'Créer',
             self::IN_PROGRESS => 'En cours',
             self::PAID => 'Soldé',
             self::CANCELLED => 'Annulé',
             self::ASSURANCE => 'Règlement assurance',
             self::CLIENT => 'Règlement client associé',
             self::PENDING_CONFIRMATION => 'En attente de confirmation',
             self::SETTLEMENT_PENDING => 'Règlement en attente',
             self::PARTIALLY_PAID => 'Réglé partiellement',
         };
     }

     /*public static function toArray(): array
     {
         return [
             self::CREATE->value => self::name(self::CREATE),
             self::IN_PROGRESS->value => self::name(self::IN_PROGRESS),
             self::PAID->value => self::name(self::PAID),
             self::CANCELLED->value => self::name(self::CANCELLED),,
         ];
     }*/
}
