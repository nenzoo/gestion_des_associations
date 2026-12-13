<?php

use App\Enums\Role;

return [
    /*
    |--------------------------------------------------------------------------
    | Adresses institutionnelles officielles — ELITE (Centre d'Excellence IT
    | d'Agadir, Université Ibn Zohr)
    |--------------------------------------------------------------------------
    |
    | Ces adresses représentent les fonctions officielles et non les personnes.
    | Elles sont résolues dynamiquement pour le titulaire actif de chaque poste
    | et restent strictement distinctes du champ utilisateurs.email utilisé
    | pour l'authentification, la récupération et l'activation des comptes.
    |
    */
    'institutional_emails' => [
        Role::ADMINISTRATEUR->value => 'admin@uiz.ma',
        Role::PRESIDENT->value => 'president@uiz.ma',
        Role::SECRETAIRE->value => 'secretaire@uiz.ma',
        Role::TRESORIER->value => 'tresorier@uiz.ma',
    ],

    /*
    |--------------------------------------------------------------------------
    | Fuseau horaire de référence pour la clôture journalière de trésorerie
    |--------------------------------------------------------------------------
    */
    'treasury_timezone' => env('ELITE_TREASURY_TIMEZONE', 'Africa/Casablanca'),
];
