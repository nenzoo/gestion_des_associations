<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Evenement\StoreEvenementRequest;
use App\Http\Requests\Evenement\UpdateEvenementRequest;
use App\Http\Resources\EvenementResource;
use App\Models\Evenement;
use App\Services\EvenementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class EvenementController extends Controller
{
    public function __construct(
        private readonly EvenementService $evenementService,
    ) {}

    public function indexPublic(Request $request): JsonResponse
    {
        $viewer = Auth::guard('sanctum')->user();

        $evenements = $this->evenementService->listPublic(
            categorie: $request->query('categorie'),
            search: $request->query('search'),
            statut: $request->query('statut'),
            viewer: $viewer instanceof \App\Models\Utilisateur ? $viewer : null,
        );

        return response()->json([
            'evenements' => EvenementResource::collection($evenements)->resolve($request),
            'categories' => Evenement::ALLOWED_CATEGORIES,
        ], 200);
    }

    public function show(Request $request, Evenement $evenement): JsonResponse
    {
        $viewer = Auth::guard('sanctum')->user();
        $utilisateur = $viewer instanceof \App\Models\Utilisateur ? $viewer : null;

        if (! Gate::forUser($utilisateur)->allows('view', $evenement)) {
            return response()->json([
                'message' => 'Événement introuvable.',
                'code' => 'EVENT_NOT_FOUND',
            ], 404);
        }

        $loaded = $this->evenementService->loadForViewer($evenement, $utilisateur);

        return response()->json([
            'evenement' => (new EvenementResource($loaded))->resolve($request),
        ], 200);
    }

    public function indexManagement(Request $request): JsonResponse
    {
        Gate::authorize('viewAnyManagement', Evenement::class);

        $result = $this->evenementService->listForManagement(
            tab: (string) $request->query('tab', 'UPCOMING'),
            categorie: $request->query('categorie'),
            search: $request->query('search'),
        );

        return response()->json([
            'evenements' => EvenementResource::collection($result['evenements'])->resolve($request),
            'brouillons' => EvenementResource::collection($result['brouillons'])->resolve($request),
            'counts' => $result['counts'],
            'categories' => Evenement::ALLOWED_CATEGORIES,
        ], 200);
    }

    public function store(StoreEvenementRequest $request): JsonResponse
    {
        Gate::authorize('create', Evenement::class);

        $evenement = $this->evenementService->create(
            author: $request->user(),
            data: $request->validated(),
            image: $request->file('image'),
        );

        $message = $evenement->isDraft()
            ? "Le brouillon « {$evenement->titre} » a été enregistré."
            : "L’événement « {$evenement->titre} » est maintenant publié.";

        return response()->json([
            'message' => $message,
            'evenement' => (new EvenementResource($evenement))->resolve($request),
        ], 201);
    }

    public function update(UpdateEvenementRequest $request, Evenement $evenement): JsonResponse
    {
        Gate::authorize('update', $evenement);

        $validated = $request->validated();
        $publish = (bool) ($validated['publier'] ?? false);
        $removeImage = (bool) ($validated['supprimer_image'] ?? false);
        $wasDraft = $evenement->isDraft();

        $updated = $this->evenementService->update(
            evenement: $evenement,
            data: $validated,
            publish: $publish,
            image: $request->file('image'),
            removeImage: $removeImage,
        );

        $message = ($wasDraft && $publish)
            ? "L’événement « {$updated->titre} » a été publié."
            : "Les modifications sur « {$updated->titre} » ont été enregistrées.";

        return response()->json([
            'message' => $message,
            'evenement' => (new EvenementResource($updated))->resolve($request),
        ], 200);
    }

    public function cancel(Request $request, Evenement $evenement): JsonResponse
    {
        Gate::authorize('cancel', $evenement);

        $result = $this->evenementService->cancel($evenement);

        return response()->json([
            'message' => "L’événement « {$result['evenement']->titre} » a été annulé.",
            'evenement' => (new EvenementResource($result['evenement']))->resolve($request),
            'cancelled_inscriptions_count' => $result['cancelled_inscriptions_count'],
        ], 200);
    }

    public function destroy(Request $request, Evenement $evenement): JsonResponse
    {
        Gate::authorize('delete', $evenement);

        $titre = $evenement->titre;
        $deletedId = $evenement->id;

        $this->evenementService->delete($evenement);

        return response()->json([
            'message' => "L’événement « {$titre} » a été supprimé.",
            'deleted_id' => $deletedId,
        ], 200);
    }
}
