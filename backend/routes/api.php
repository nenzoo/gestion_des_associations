<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AnnonceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BureauController;
use App\Http\Controllers\Api\DemandeAdhesionController;
use App\Http\Controllers\Api\EvenementController;
use App\Http\Controllers\Api\InscriptionController;
use App\Http\Controllers\Api\MembreController;
use App\Http\Controllers\Api\OperationFinanciereController;
use App\Http\Controllers\Api\PublicContactController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    DB::select('SELECT 1');

    return response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'database' => 'connected',
    ]);
});

// Authentification SPA Sanctum (session + cookies)
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/activation-mot-de-passe', [AuthController::class, 'activateAccount'])->middleware('throttle:login');

// Soumission publique d'une demande d'adhésion
Route::post('/demandes-adhesion', [DemandeAdhesionController::class, 'store'])
    ->middleware('throttle:membership-request');

// Catalogue public des événements (exclut les brouillons)
Route::get('/evenements', [EvenementController::class, 'indexPublic']);
Route::get('/evenements/{evenement}', [EvenementController::class, 'show']);

// Annonces publiques (lecture seule)
Route::get('/annonces', [AnnonceController::class, 'index']);
Route::get('/annonces/{annonce}', [AnnonceController::class, 'show']);

// Adresses institutionnelles publiques des postes actuellement occupés
Route::get('/contacts-institutionnels', [PublicContactController::class, 'index']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::middleware('active.member')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);

        // Espace étudiant : inscriptions aux événements (ETUDIANT actif uniquement)
        Route::middleware('role:ETUDIANT')->group(function (): void {
            Route::get('/mes-inscriptions', [InscriptionController::class, 'myRegistrations']);
            Route::post('/evenements/{evenement}/inscription', [InscriptionController::class, 'register']);
            Route::delete('/evenements/{evenement}/inscription', [InscriptionController::class, 'cancel']);
        });

        // Gestion quotidienne (Présidence et Secrétariat uniquement)
        Route::middleware('role:PRESIDENT,SECRETAIRE')->group(function (): void {
            Route::get('/demandes-adhesion', [DemandeAdhesionController::class, 'index']);
            Route::get('/demandes-adhesion/{demandeAdhesion}', [DemandeAdhesionController::class, 'show']);
            Route::post('/demandes-adhesion/{demandeAdhesion}/accepter', [DemandeAdhesionController::class, 'accept']);
            Route::post('/demandes-adhesion/{demandeAdhesion}/refuser', [DemandeAdhesionController::class, 'refuse']);

            Route::get('/membres', [MembreController::class, 'index']);
            Route::get('/membres/{utilisateur}', [MembreController::class, 'show']);
            Route::post('/membres/{utilisateur}/revoquer', [MembreController::class, 'revoke']);
            Route::post('/membres/{utilisateur}/reactiver', [MembreController::class, 'reactivate']);

            Route::get('/gestion/evenements', [EvenementController::class, 'indexManagement']);
            Route::get('/gestion/evenements/{evenement}/inscriptions', [InscriptionController::class, 'eventRegistrationsForManagement']);
            Route::post('/evenements', [EvenementController::class, 'store']);
            Route::put('/evenements/{evenement}', [EvenementController::class, 'update']);
            Route::post('/evenements/{evenement}/annuler', [EvenementController::class, 'cancel']);
            Route::delete('/evenements/{evenement}', [EvenementController::class, 'destroy']);

            Route::post('/annonces', [AnnonceController::class, 'store']);
            Route::put('/annonces/{annonce}', [AnnonceController::class, 'update']);
            Route::delete('/annonces/{annonce}', [AnnonceController::class, 'destroy']);
        });

        // Trésorerie — Lecture autorisée au Trésorier et à la Présidence uniquement
        Route::middleware('role:TRESORIER,PRESIDENT')->group(function (): void {
            Route::get('/operations-financieres', [OperationFinanciereController::class, 'index']);
            Route::get('/operations-financieres/audit', [OperationFinanciereController::class, 'auditIndex']);
            Route::get('/operations-financieres/{operationFinanciere}', [OperationFinanciereController::class, 'show']);
        });

        // Trésorerie — Écriture strictement réservée au Trésorier
        Route::middleware('role:TRESORIER')->group(function (): void {
            Route::post('/operations-financieres', [OperationFinanciereController::class, 'store']);
            Route::put('/operations-financieres/{operationFinanciere}', [OperationFinanciereController::class, 'update']);
            Route::delete('/operations-financieres/{operationFinanciere}', [OperationFinanciereController::class, 'destroy']);
            Route::post('/operations-financieres/{operationFinanciere}/regulariser', [OperationFinanciereController::class, 'regularize']);
            Route::get('/tresorerie/paiements-inscriptions', [InscriptionController::class, 'treasuryPayments']);
            Route::post('/inscriptions/{inscription}/confirmer-paiement', [InscriptionController::class, 'confirmPayment']);
        });

        // Gestion du bureau — Nomination / remplacement Secrétaire et Trésorier (PRESIDENT uniquement)
        Route::middleware('role:PRESIDENT')->prefix('bureau')->group(function (): void {
            Route::get('/', [BureauController::class, 'index']);
            Route::post('/nommer', [BureauController::class, 'assign']);
        });

        // Administration système (ADMINISTRATEUR uniquement)
        Route::middleware('role:ADMINISTRATEUR')->prefix('admin')->group(function (): void {
            Route::get('/president-initial', [AdminController::class, 'initialPresidentStatus']);
            Route::post('/president-initial', [AdminController::class, 'storeInitialPresident']);
            Route::get('/candidats-presidence', [AdminController::class, 'listPresidentCandidates']);
            Route::post('/president/changer', [AdminController::class, 'changePresident']);
            Route::get('/acces', [AdminController::class, 'listBoardAccess']);
            Route::post('/acces/{utilisateur}/desactiver', [AdminController::class, 'deactivateBoardAccess']);
            Route::post('/acces/{utilisateur}/reactiver', [AdminController::class, 'reactivateBoardAccess']);
        });
    });
});
