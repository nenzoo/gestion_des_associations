<?php

namespace App\Providers;

use App\Models\Annonce;
use App\Models\DemandeAdhesion;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\OperationFinanciere;
use App\Models\Utilisateur;
use App\Policies\AnnoncePolicy;
use App\Policies\DemandeAdhesionPolicy;
use App\Policies\EvenementPolicy;
use App\Policies\InscriptionPolicy;
use App\Policies\OperationFinancierePolicy;
use App\Policies\UtilisateurPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Annonce::class, AnnoncePolicy::class);
        Gate::policy(DemandeAdhesion::class, DemandeAdhesionPolicy::class);
        Gate::policy(Evenement::class, EvenementPolicy::class);
        Gate::policy(Inscription::class, InscriptionPolicy::class);
        Gate::policy(OperationFinanciere::class, OperationFinancierePolicy::class);
        Gate::policy(Utilisateur::class, UtilisateurPolicy::class);

        RateLimiter::for('login', function (Request $request): Limit {
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(10)
                ->by($email.'|'.$request->ip())
                ->response(function () {
                    return response()->json([
                        'message' => 'Trop de tentatives de connexion. Réessaie dans une minute.',
                        'code' => 'TOO_MANY_ATTEMPTS',
                    ], 429);
                });
        });

        RateLimiter::for('membership-request', function (Request $request): Limit {
            return Limit::perMinute(15)
                ->by($request->ip())
                ->response(function () {
                    return response()->json([
                        'message' => 'Trop de demandes envoyées. Merci de patienter une minute.',
                        'code' => 'TOO_MANY_ATTEMPTS',
                    ], 429);
                });
        });
    }
}
