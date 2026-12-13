<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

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
            if (! $utilisateur->isAccountActive()) {
                throw new BusinessRuleException(
                    message: 'Votre compte a été désactivé par l’administration.',
                    errorCode: 'ACCOUNT_DISABLED',
                    statusCode: 403,
                );
            }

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

        Auth::forgetGuards();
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

    public function activateAccount(string $email, string $token, string $password): Utilisateur
    {
        $normalizedEmail = mb_strtolower(trim($email));

        $utilisateur = Utilisateur::query()
            ->where('email', $normalizedEmail)
            ->orWhere('email_personnel', $normalizedEmail)
            ->first();

        if ($utilisateur !== null && ! $utilisateur->isAdmin() && ! $utilisateur->isAccountActive()) {
            throw new BusinessRuleException(
                message: 'Votre compte a été désactivé par l’administration.',
                errorCode: 'ACCOUNT_DISABLED',
                statusCode: 403,
            );
        }

        if ($utilisateur !== null && ! $utilisateur->isAdmin() && $utilisateur->isRevoked()) {
            Password::broker()->deleteToken($utilisateur);

            throw new BusinessRuleException(
                message: 'Votre accès membre a été révoqué par le bureau.',
                errorCode: 'MEMBERSHIP_REVOKED',
                statusCode: 403,
            );
        }

        $brokerEmail = $utilisateur !== null
            ? $utilisateur->getEmailForPasswordReset()
            : $normalizedEmail;

        $status = Password::broker()->reset(
            [
                'email' => $brokerEmail,
                'token' => $token,
                'password' => $password,
                'password_confirmation' => $password,
            ],
            function (Utilisateur $user, string $newPassword): void {
                $user->forceFill([
                    'mot_de_passe' => $newPassword,
                    'remember_token' => Str::random(60),
                ])->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET || $utilisateur === null) {
            throw new BusinessRuleException(
                message: 'Ce lien d’activation est invalide ou a expiré.',
                errorCode: 'INVALID_OR_EXPIRED_TOKEN',
                statusCode: 422,
                field: 'token',
            );
        }

        return $utilisateur->fresh();
    }
}
