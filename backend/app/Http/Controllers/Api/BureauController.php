<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bureau\AssignBureauRoleRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use App\Services\BureauService;
use App\Services\InstitutionalEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BureauController extends Controller
{
    public function __construct(
        private readonly BureauService $bureauService,
        private readonly InstitutionalEmailService $institutionalEmailService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('manageBureauRoles', Utilisateur::class);

        $overview = $this->bureauService->overview(
            search: $request->query('search'),
        );

        return response()->json([
            'secretaire' => $overview['secretaire'] !== null
                ? (new UtilisateurResource($overview['secretaire']))->resolve($request)
                : null,
            'tresorier' => $overview['tresorier'] !== null
                ? (new UtilisateurResource($overview['tresorier']))->resolve($request)
                : null,
            'adresses_institutionnelles' => [
                Role::SECRETAIRE->value => $this->institutionalEmailService->emailForRole(Role::SECRETAIRE),
                Role::TRESORIER->value => $this->institutionalEmailService->emailForRole(Role::TRESORIER),
            ],
            'candidats' => UtilisateurResource::collection($overview['candidats'])->resolve($request),
        ], 200);
    }

    public function assign(AssignBureauRoleRequest $request): JsonResponse
    {
        Gate::authorize('manageBureauRoles', Utilisateur::class);

        $validated = $request->validated();
        $targetRole = Role::from((string) $validated['role']);
        $candidateId = (int) $validated['utilisateur_id'];

        $result = $this->bureauService->assignRole(
            president: $request->user(),
            targetRole: $targetRole,
            candidateId: $candidateId,
        );

        $newHolder = $result['nouveau_titulaire'];
        $previousHolder = $result['ancien_titulaire'];
        $roleLabel = $targetRole === Role::SECRETAIRE ? 'Secrétaire' : 'Trésorier';

        $message = $previousHolder !== null
            ? "{$newHolder->prenom} {$newHolder->nom} remplace {$previousHolder->prenom} {$previousHolder->nom} au poste de {$roleLabel}."
            : "{$newHolder->prenom} {$newHolder->nom} a été nommé(e) au poste de {$roleLabel}.";

        return response()->json([
            'message' => $message,
            'role' => $targetRole->value,
            'ancien_titulaire' => $previousHolder !== null
                ? (new UtilisateurResource($previousHolder))->resolve($request)
                : null,
            'nouveau_titulaire' => (new UtilisateurResource($newHolder))->resolve($request),
        ], 200);
    }
}
