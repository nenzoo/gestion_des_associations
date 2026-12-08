<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EvenementResource;
use App\Http\Resources\InscriptionResource;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Services\InscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InscriptionController extends Controller
{
    public function __construct(
        private readonly InscriptionService $inscriptionService,
    ) {}

    public function myRegistrations(Request $request): JsonResponse
    {
        Gate::authorize('viewOwn', Inscription::class);

        $result = $this->inscriptionService->listForStudent($request->user());

        return response()->json([
            'inscriptions' => InscriptionResource::collection($result['inscriptions'])->resolve($request),
            'suggestions' => EvenementResource::collection($result['suggestions'])->resolve($request),
            'confirmed_count' => $result['inscriptions']->count(),
        ], 200);
    }

    public function register(Request $request, Evenement $evenement): JsonResponse
    {
        Gate::authorize('register', Inscription::class);

        $result = $this->inscriptionService->register($request->user(), $evenement);

        return response()->json([
            'message' => "Ton inscription à « {$result['evenement']->titre} » est confirmée.",
            'inscription' => (new InscriptionResource($result['inscription']))->resolve($request),
            'evenement' => (new EvenementResource($result['evenement']))->resolve($request),
            'reactivated' => $result['reactivated'],
        ], $result['reactivated'] ? 200 : 201);
    }

    public function cancel(Request $request, Evenement $evenement): JsonResponse
    {
        Gate::authorize('cancel', Inscription::class);

        $result = $this->inscriptionService->cancel($request->user(), $evenement);

        return response()->json([
            'message' => "Ton inscription à « {$result['evenement']->titre} » a été annulée.",
            'inscription' => (new InscriptionResource($result['inscription']))->resolve($request),
            'evenement' => (new EvenementResource($result['evenement']))->resolve($request),
        ], 200);
    }
}
