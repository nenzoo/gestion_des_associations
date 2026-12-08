<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ActivateAccountRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UtilisateurResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $utilisateur = $this->authService->login(
            email: $validated['email'],
            password: $validated['password'],
            remember: (bool) ($validated['remember'] ?? false),
            request: $request,
        );

        return response()->json([
            'message' => 'Connexion réussie.',
            'user' => (new UtilisateurResource($utilisateur))->resolve($request),
        ], 200);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => (new UtilisateurResource($request->user()))->resolve($request),
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request);

        return response()->json([
            'message' => 'Déconnexion réussie.',
        ], 200);
    }

    public function activateAccount(ActivateAccountRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $this->authService->activateAccount(
            email: $validated['email'],
            token: $validated['token'],
            password: $validated['password'],
        );

        return response()->json([
            'message' => 'Ton mot de passe a bien été enregistré. Tu peux maintenant te connecter.',
        ], 200);
    }
}
