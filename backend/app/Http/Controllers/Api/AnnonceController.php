<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Annonce\StoreAnnonceRequest;
use App\Http\Requests\Annonce\UpdateAnnonceRequest;
use App\Http\Resources\AnnonceResource;
use App\Models\Annonce;
use App\Services\AnnonceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AnnonceController extends Controller
{
    public function __construct(
        private readonly AnnonceService $annonceService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $limitParam = $request->query('limit');
        $limit = null;
        if ($limitParam !== null && $limitParam !== '' && ctype_digit((string) $limitParam)) {
            $parsed = (int) $limitParam;
            if ($parsed > 0) {
                $limit = min($parsed, AnnonceService::MAX_PUBLIC_LIMIT);
            }
        }

        $annonces = $this->annonceService->listPublic(
            search: $request->query('search'),
            categorie: $request->query('categorie'),
            limit: $limit,
        );

        return response()->json([
            'annonces' => AnnonceResource::collection($annonces)->resolve($request),
            'categories' => Annonce::ALLOWED_CATEGORIES,
            'total_count' => $annonces->count(),
            'total_published_count' => $this->annonceService->countAll(),
        ], 200);
    }

    public function show(Request $request, Annonce $annonce): JsonResponse
    {
        $annonce->load('utilisateur');

        return response()->json([
            'annonce' => (new AnnonceResource($annonce))->resolve($request),
        ], 200);
    }

    public function store(StoreAnnonceRequest $request): JsonResponse
    {
        Gate::authorize('create', Annonce::class);

        $annonce = $this->annonceService->create(
            author: $request->user(),
            data: $request->validated(),
            image: $request->file('image'),
        );

        return response()->json([
            'message' => "L’annonce « {$annonce->titre} » est maintenant publiée.",
            'annonce' => (new AnnonceResource($annonce))->resolve($request),
        ], 201);
    }

    public function update(UpdateAnnonceRequest $request, Annonce $annonce): JsonResponse
    {
        Gate::authorize('update', $annonce);

        $validated = $request->validated();

        $updated = $this->annonceService->update(
            annonce: $annonce,
            data: $validated,
            image: $request->file('image'),
            removeImage: (bool) ($validated['supprimer_image'] ?? false),
        );

        return response()->json([
            'message' => "Les modifications sur « {$updated->titre} » ont été enregistrées.",
            'annonce' => (new AnnonceResource($updated))->resolve($request),
        ], 200);
    }

    public function destroy(Request $request, Annonce $annonce): JsonResponse
    {
        Gate::authorize('delete', $annonce);

        $titre = $annonce->titre;
        $deletedId = $annonce->id;

        $this->annonceService->delete($annonce);

        return response()->json([
            'message' => "L’annonce « {$titre} » a été supprimée.",
            'deleted_id' => $deletedId,
        ], 200);
    }
}
