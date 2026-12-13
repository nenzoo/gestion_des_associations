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
use Illuminate\Http\UploadedFile;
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
            typePublication: $request->query('type_publication'),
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
        $annonce->load(['utilisateur', 'images']);

        return response()->json([
            'annonce' => (new AnnonceResource($annonce))->resolve($request),
        ], 200);
    }

    public function store(StoreAnnonceRequest $request): JsonResponse
    {
        Gate::authorize('create', Annonce::class);

        $additionalFiles = $this->extractUploadedFiles($request, 'images_supplementaires');

        $annonce = $this->annonceService->create(
            author: $request->user(),
            data: $request->validated(),
            image: $request->file('image'),
            additionalImages: $additionalFiles,
        );

        return response()->json([
            'message' => "La publication « {$annonce->titre} » est maintenant publiée.",
            'annonce' => (new AnnonceResource($annonce))->resolve($request),
        ], 201);
    }

    public function update(UpdateAnnonceRequest $request, Annonce $annonce): JsonResponse
    {
        Gate::authorize('update', $annonce);

        $validated = $request->validated();
        $additionalFiles = $this->extractUploadedFiles($request, 'images_supplementaires');
        $removeImageIds = array_values(array_map(
            static fn (mixed $id): int => (int) $id,
            (array) ($validated['supprimer_images_ids'] ?? [])
        ));

        $updated = $this->annonceService->update(
            annonce: $annonce,
            data: $validated,
            image: $request->file('image'),
            removeImage: (bool) ($validated['supprimer_image'] ?? false),
            additionalImages: $additionalFiles,
            removeImageIds: $removeImageIds,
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
            'message' => "La publication « {$titre} » a été supprimée.",
            'deleted_id' => $deletedId,
        ], 200);
    }

    /**
     * @return list<UploadedFile>
     */
    private function extractUploadedFiles(Request $request, string $key): array
    {
        $raw = $request->file($key);
        if ($raw instanceof UploadedFile) {
            return [$raw];
        }

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(
            $raw,
            static fn (mixed $file): bool => $file instanceof UploadedFile
        ));
    }
}
