<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    public function login(string $email, string $password, bool $remember, Request $request): Utilisateur
    {
        $normalizedEmail = mb_strtolower(trim($email));

        $utilisateur = Utilisateur::query()
            ->where('email', $normalizedEmail)
            ->first();

        if (! $utilisateur || ! Hash::check($password, $utilisateur->mot_de_passe)) {
            throw new BusinessRuleException(
                message: 'Adresse e-mail ou mot de passe incorrect.',
                errorCode: 'INVALID_CREDENTIALS',
                statusCode: 401,
            );
        }

        if (! $utilisateur->isAdmin()) {
            if ($utilisateur->isRevoked()) {
                throw new BusinessRuleException(
                    message: 'Votre accès membre a été révoqué par le bureau.',
                    errorCode: 'MEMBERSHIP_REVOKED',
                    statusCode: 403,
                    extra: [
                        'motif_revocation' => $utilisateur->motif_revocation,
                        'date_revocation' => $utilisateur->date_revocation?->toIso8601String(),
                    ],
                );
            }

            if (! $utilisateur->isActiveMember()) {
                throw new BusinessRuleException(
                    message: 'Votre compte n’est pas actif.',
                    errorCode: 'ACCOUNT_INACTIVE',
                    statusCode: 403,
                );
            }
        }

        Auth::guard('web')->login($utilisateur, $remember);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return $utilisateur;
    }

    public function logout(Request $request): void
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::forgetGuards();
    }
}
