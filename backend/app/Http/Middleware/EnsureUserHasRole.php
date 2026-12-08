<?php

namespace App\Http\Middleware;

use App\Models\Utilisateur;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $utilisateur = $request->user();

        if (! $utilisateur instanceof Utilisateur) {
            return response()->json([
                'message' => 'Authentification requise.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        if (! in_array($utilisateur->role->value, $roles, true)) {
            return response()->json([
                'message' => 'Vous n’avez pas les autorisations nécessaires pour effectuer cette action.',
                'code' => 'FORBIDDEN_ROLE',
            ], 403);
        }

        return $next($request);
    }
}
