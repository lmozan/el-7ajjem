<?php

namespace App\Enum;

/**
 * Liste fermée des catégories : impossible d'enregistrer une valeur inventée.
 */
enum ServiceCategory: string
{
    case Coupe = 'coupe';
    case Barbe = 'barbe';
    case Soin = 'soin';
    case Forfait = 'forfait';

    public function label(): string
    {
        return match ($this) {
            self::Coupe => 'Coupe',
            self::Barbe => 'Barbe',
            self::Soin => 'Soin',
            self::Forfait => 'Forfait',
        };
    }
}
