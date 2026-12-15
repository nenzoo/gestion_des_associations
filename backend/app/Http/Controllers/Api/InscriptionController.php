<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EvenementResource;
use App\Http\Resources\InscriptionResource;
use App\Http\Resources\OperationFinanciereResource;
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
            'confirmed_count' => $result['confirmed_count'],
            'pending_count' => $result['pending_count'],
        ], 200);
    }

    public function register(Request $request, Evenement $evenement): JsonResponse
    {
        Gate::authorize('register', Inscription::class);

        $result = $this->inscriptionService->register($request->user(), $evenement);

        $message = $result['requires_payment']
            ? InscriptionService::PENDING_PAYMENT_MESSAGE
            : "Ton inscription à « {$result['evenement']->titre} » est confirmée.";

        return response()->json([
            'message' => $message,
            'inscription' => (new InscriptionResource($result['inscription']))->resolve($request),
            'evenement' => (new EvenementResource($result['evenement']))->resolve($request),
            'reactivated' => $result['reactivated'],
            'requires_payment' => $result['requires_payment'],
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

    public function treasuryPayments(Request $request): JsonResponse
    {
        Gate::authorize('viewPaymentsForTreasury', Inscription::class);

        $result = $this->inscriptionService->listPaymentsForTreasury(
            statut: $request->query('statut') !== null ? (string) $request->query('statut') : null,
            search: $request->query('search') !== null ? (string) $request->query('search') : null,
        );

        return response()->json([
            'inscriptions' => InscriptionResource::collection($result['inscriptions'])->resolve($request),
            'counts' => $result['counts'],
        ], 200);
    }

    public function confirmPayment(Request $request, Inscription $inscription): JsonResponse
    {
        Gate::authorize('confirmPayment', Inscription::class);

        $result = $this->inscriptionService->confirmPayment($request->user(), $inscription);

        return response()->json([
            'message' => "Paiement confirmé pour « {$result['evenement']->titre} ». La recette correspondante a été enregistrée en trésorerie.",
            'inscription' => (new InscriptionResource($result['inscription']))->resolve($request),
            'operation' => (new OperationFinanciereResource($result['operation']))->resolve($request),
            'evenement' => (new EvenementResource($result['evenement']))->resolve($request),
        ], 200);
    }

    public function eventRegistrationsForManagement(Request $request, Evenement $evenement): JsonResponse
    {
        Gate::authorize('viewEventRegistrationsForManagement', Inscription::class);

        $result = $this->inscriptionService->listForEventManagement($evenement);

        return response()->json([
            'evenement' => (new EvenementResource($result['evenement']))->resolve($request),
            'inscriptions' => InscriptionResource::collection($result['inscriptions'])->resolve($request),
            'counts' => $result['counts'],
        ], 200);
    }
}
