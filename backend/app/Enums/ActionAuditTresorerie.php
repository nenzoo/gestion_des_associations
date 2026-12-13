<?php

namespace App\Enums;

enum ActionAuditTresorerie: string
{
    case CREATION = 'CREATION';
    case MODIFICATION = 'MODIFICATION';
    case SUPPRESSION = 'SUPPRESSION';
    case REGULARISATION = 'REGULARISATION';

    public function label(): string
    {
        return match ($this) {
            self::CREATION => 'Création',
            self::MODIFICATION => 'Modification',
            self::SUPPRESSION => 'Suppression',
            self::REGULARISATION => 'Régularisation',
        };
    }
}
