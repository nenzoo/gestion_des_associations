<?php

use App\Services\InscriptionService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('inscriptions:expirer-paiements', function () {
    $expiredCount = InscriptionService::expireStalePendingRequests();
    $this->info("{$expiredCount} demande(s) de paiement expirée(s) et libérée(s).");
})->purpose('Expire automatiquement les demandes d’inscription payantes dépassant 24 heures');

Schedule::command('inscriptions:expirer-paiements')->everyFiveMinutes();
