<?php

namespace App\Enums;

enum Role: string
{
    case ADMINISTRATEUR = 'ADMINISTRATEUR';
    case ETUDIANT = 'ETUDIANT';
    case PRESIDENT = 'PRESIDENT';
    case SECRETAIRE = 'SECRETAIRE';
    case TRESORIER = 'TRESORIER';
}
