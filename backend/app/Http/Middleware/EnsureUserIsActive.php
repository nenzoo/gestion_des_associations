<?php

namespace App\Http\Middleware;

use App\Models\Utilisateur;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = $request->user();

        if (! $utilisateur instanceof Utilisateur) {
            return response()->json([
                'message' => 'Authentification requise.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        $utilisateur = $utilisateur->fresh();

        if (! $utilisateur instanceof Utilisateur) {
            $this->terminateSessionIfPresent($request);

            return response()->json([
                'message' => 'Authentification requise.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        if ($utilisateur->isAdmin()) {
            return $next($request);
        }

        if (! $utilisateur->isAccountActive()) {
            $this->terminateSessionIfPresent($request);

            return response()->json([
                'message' => 'Votre compte a été désactivé par l’administration.',
                'code' => 'ACCOUNT_DISABLED',
            ], 403);
        }

        if ($utilisateur->isRevoked()) {
            $this->terminateSessionIfPresent($request);

            return response()->json([
                'message' => 'Votre accès membre a été révoqué par le bureau.',
                'code' => 'MEMBERSHIP_REVOKED',
                'motif_revocation' => $utilisateur->motif_revocation,
                'date_revocation' => $utilisateur->date_revocation?->toIso8601String(),
            ], 403);
        }

        if (! $utilisateur->isActiveMember()) {
            $this->terminateSessionIfPresent($request);

            return response()->json([
                'message' => 'Votre compte n’est pas actif.',
                'code' => 'ACCOUNT_INACTIVE',
            ], 403);
        }

        return $next($request);
    }

    private function terminateSessionIfPresent(Request $request): void
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::forgetGuards();
    }
}
