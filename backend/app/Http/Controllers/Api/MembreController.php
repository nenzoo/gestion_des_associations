<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Membre\RevokeMembreRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use App\Services\MembreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MembreController extends Controller
{
    public function __construct(
        private readonly MembreService $membreService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Utilisateur::class);

        $result = $this->membreService->list(
            statut: $request->query('statut'),
            search: $request->query('search'),
        );

        return response()->json([
            'membres' => UtilisateurResource::collection($result['membres'])->resolve($request),
            'counts' => $result['counts'],
        ], 200);
    }

    public function show(Request $request, Utilisateur $utilisateur): JsonResponse
    {
        Gate::authorize('view', $utilisateur);

        return response()->json([
            'membre' => (new UtilisateurResource($utilisateur))->resolve($request),
        ], 200);
    }

    public function revoke(RevokeMembreRequest $request, Utilisateur $utilisateur): JsonResponse
    {
        Gate::authorize('revoke', $utilisateur);

        $validated = $request->validated();
        $result = $this->membreService->revoke(
            membre: $utilisateur,
            motif: $validated['motif_revocation'],
        );

        return response()->json([
            'message' => sprintf(
                'L’adhésion de %s %s a été révoquée.',
                $result['membre']->prenom,
                $result['membre']->nom,
            ),
            'membre' => (new UtilisateurResource($result['membre']))->resolve($request),
            'cancelled_inscriptions_count' => $result['cancelled_inscriptions_count'],
        ], 200);
    }

    public function reactivate(Request $request, Utilisateur $utilisateur): JsonResponse
    {
        Gate::authorize('reactivate', $utilisateur);

        $membre = $this->membreService->reactivate($utilisateur);

        return response()->json([
            'message' => sprintf(
                'L’adhésion de %s %s a été réactivée.',
                $membre->prenom,
                $membre->nom,
            ),
            'membre' => (new UtilisateurResource($membre))->resolve($request),
        ], 200);
    }
}
