<?php

namespace App\Enums;

enum TypePublication: string
{
    case ANNONCE_COURTE = 'ANNONCE_COURTE';
    case ARTICLE_DETAILLE = 'ARTICLE_DETAILLE';

    public function label(): string
    {
        return match ($this) {
            self::ANNONCE_COURTE => 'Annonce courte',
            self::ARTICLE_DETAILLE => 'Article détaillé',
        };
    }
}
