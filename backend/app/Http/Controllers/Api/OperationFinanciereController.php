<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tresorerie\RegularizeOperationFinanciereRequest;
use App\Http\Requests\Tresorerie\StoreOperationFinanciereRequest;
use App\Http\Requests\Tresorerie\UpdateOperationFinanciereRequest;
use App\Http\Resources\OperationFinanciereAuditResource;
use App\Http\Resources\OperationFinanciereResource;
use App\Models\OperationFinanciere;
use App\Services\TresorerieService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OperationFinanciereController extends Controller
{
    public function __construct(
        private readonly TresorerieService $tresorerieService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', OperationFinanciere::class);

        $overview = $this->tresorerieService->overview(
            search: $request->query('search'),
            type: $request->query('type'),
            period: $request->query('period'),
        );

        return response()->json([
            'operations' => OperationFinanciereResource::collection($overview['operations'])->resolve($request),
            'synthese' => $overview['synthese'],
            'mensuel' => $overview['mensuel'],
            'periodes' => $overview['periodes'],
            'categories' => OperationFinanciere::ALLOWED_CATEGORIES,
            'filtered_count' => $overview['filtered_count'],
            'date_comptable_courante' => $overview['date_comptable_courante'],
            'fuseau_horaire' => $overview['fuseau_horaire'],
        ], 200);
    }

    public function show(Request $request, OperationFinanciere $operationFinanciere): JsonResponse
    {
        Gate::authorize('view', $operationFinanciere);

        $operationFinanciere->load(['utilisateur', 'operationOrigine'])->loadCount('regularisations');

        return response()->json([
            'operation' => (new OperationFinanciereResource($operationFinanciere))->resolve($request),
        ], 200);
    }

    public function store(StoreOperationFinanciereRequest $request): JsonResponse
    {
        Gate::authorize('create', OperationFinanciere::class);

        $operation = $this->tresorerieService->create(
            author: $request->user(),
            data: $request->validated(),
        );

        $aggregates = $this->tresorerieService->computeGlobalAggregates();

        return response()->json([
            'message' => "La transaction « {$operation->description} » a été ajoutée.",
            'operation' => (new OperationFinanciereResource($operation))->resolve($request),
            'synthese' => $aggregates['synthese'],
            'mensuel' => $aggregates['mensuel'],
            'periodes' => $aggregates['periodes'],
        ], 201);
    }

    public function update(UpdateOperationFinanciereRequest $request, OperationFinanciere $operationFinanciere): JsonResponse
    {
        Gate::authorize('update', $operationFinanciere);

        $updated = $this->tresorerieService->update(
            actor: $request->user(),
            operation: $operationFinanciere,
            data: $request->validated(),
        );

        $aggregates = $this->tresorerieService->computeGlobalAggregates();

        return response()->json([
            'message' => "Les modifications sur « {$updated->description} » ont été enregistrées.",
            'operation' => (new OperationFinanciereResource($updated))->resolve($request),
            'synthese' => $aggregates['synthese'],
            'mensuel' => $aggregates['mensuel'],
            'periodes' => $aggregates['periodes'],
        ], 200);
    }

    public function destroy(Request $request, OperationFinanciere $operationFinanciere): JsonResponse
    {
        Gate::authorize('delete', $operationFinanciere);

        $description = $operationFinanciere->description;
        $deletedId = $operationFinanciere->id;

        $this->tresorerieService->delete(
            actor: $request->user(),
            operation: $operationFinanciere,
        );

        $aggregates = $this->tresorerieService->computeGlobalAggregates();

        return response()->json([
            'message' => "La transaction « {$description} » a été supprimée.",
            'deleted_id' => $deletedId,
            'synthese' => $aggregates['synthese'],
            'mensuel' => $aggregates['mensuel'],
            'periodes' => $aggregates['periodes'],
        ], 200);
    }

    public function regularize(
        RegularizeOperationFinanciereRequest $request,
        OperationFinanciere $operationFinanciere,
    ): JsonResponse {
        Gate::authorize('create', OperationFinanciere::class);

        $regularization = $this->tresorerieService->regularize(
            author: $request->user(),
            originOperation: $operationFinanciere,
            data: $request->validated(),
        );

        $aggregates = $this->tresorerieService->computeGlobalAggregates();

        return response()->json([
            'message' => "L’écriture de régularisation « {$regularization->description} » a été enregistrée.",
            'operation' => (new OperationFinanciereResource($regularization))->resolve($request),
            'synthese' => $aggregates['synthese'],
            'mensuel' => $aggregates['mensuel'],
            'periodes' => $aggregates['periodes'],
        ], 201);
    }

    public function auditIndex(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', OperationFinanciere::class);

        $rawOperationId = $request->query('operation_id');
        $operationId = is_numeric($rawOperationId) ? (int) $rawOperationId : null;
        $rawLimit = $request->query('limit');
        $limit = is_numeric($rawLimit) ? (int) $rawLimit : 50;

        $logs = $this->tresorerieService->listAuditLogs(
            operationId: $operationId,
            limit: $limit,
        );

        return response()->json([
            'audits' => OperationFinanciereAuditResource::collection($logs)->resolve($request),
            'count' => $logs->count(),
            'fuseau_horaire' => TresorerieService::accountingTimezone(),
        ], 200);
    }
}
