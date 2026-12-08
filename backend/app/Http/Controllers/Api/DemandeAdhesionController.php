<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DemandeAdhesion\AcceptDemandeAdhesionRequest;
use App\Http\Requests\DemandeAdhesion\RefuseDemandeAdhesionRequest;
use App\Http\Requests\DemandeAdhesion\StoreDemandeAdhesionRequest;
use App\Http\Resources\DemandeAdhesionResource;
use App\Http\Resources\UtilisateurResource;
use App\Models\DemandeAdhesion;
use App\Services\DemandeAdhesionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DemandeAdhesionController extends Controller
{
    public function __construct(
        private readonly DemandeAdhesionService $demandeAdhesionService,
    ) {}

    public function store(StoreDemandeAdhesionRequest $request): JsonResponse
    {
        $demande = $this->demandeAdhesionService->submit($request->validated());

        return response()->json([
            'message' => 'Ta demande d’adhésion a bien été enregistrée.',
            'demande' => (new DemandeAdhesionResource($demande))->resolve($request),
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', DemandeAdhesion::class);

        $result = $this->demandeAdhesionService->list(
            statut: $request->query('statut'),
            search: $request->query('search'),
            sort: (string) $request->query('sort', 'oldest'),
        );

        return response()->json([
            'demandes' => DemandeAdhesionResource::collection($result['demandes'])->resolve($request),
            'recent_decisions' => DemandeAdhesionResource::collection($result['recent_decisions'])->resolve($request),
            'counts' => $result['counts'],
        ], 200);
    }

    public function show(Request $request, DemandeAdhesion $demandeAdhesion): JsonResponse
    {
        Gate::authorize('view', $demandeAdhesion);

        $demandeAdhesion->loadMissing('utilisateur');

        return response()->json([
            'demande' => (new DemandeAdhesionResource($demandeAdhesion))->resolve($request),
        ], 200);
    }

    public function accept(AcceptDemandeAdhesionRequest $request, DemandeAdhesion $demandeAdhesion): JsonResponse
    {
        Gate::authorize('accept', $demandeAdhesion);

        $validated = $request->validated();
        $result = $this->demandeAdhesionService->accept(
            demande: $demandeAdhesion,
            initialPassword: $validated['mot_de_passe'] ?? null,
        );

        return response()->json([
            'message' => sprintf(
                'L’adhésion de %s %s a été acceptée.',
                $result['demande']->prenom,
                $result['demande']->nom,
            ),
            'demande' => (new DemandeAdhesionResource($result['demande']))->resolve($request),
            'utilisateur' => (new UtilisateurResource($result['utilisateur']))->resolve($request),
        ], 200);
    }

    public function refuse(RefuseDemandeAdhesionRequest $request, DemandeAdhesion $demandeAdhesion): JsonResponse
    {
        Gate::authorize('refuse', $demandeAdhesion);

        $validated = $request->validated();
        $demande = $this->demandeAdhesionService->refuse(
            demande: $demandeAdhesion,
            motif: $validated['motif'],
        );

        return response()->json([
            'message' => sprintf(
                'La demande de %s %s a été refusée.',
                $demande->prenom,
                $demande->nom,
            ),
            'demande' => (new DemandeAdhesionResource($demande))->resolve($request),
        ], 200);
    }
}
