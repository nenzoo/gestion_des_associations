<?php

namespace App\Enums;

enum StatutEvenement: string
{
    case BROUILLON = 'BROUILLON';
    case A_VENIR = 'A_VENIR';
    case TERMINE = 'TERMINE';
    case ANNULE = 'ANNULE';
}
