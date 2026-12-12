<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangePresidentRequest;
use App\Http\Requests\Admin\StoreInitialPresidentRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use App\Services\AdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminController extends Controller
{
    public function __construct(
        private readonly AdminService $adminService,
    ) {}

    public function initialPresidentStatus(Request $request): JsonResponse
    {
        Gate::authorize('viewAdminAccess', Utilisateur::class);

        $status = $this->adminService->getInitialPresidentStatus();

        $presidentPayload = null;
        if ($status['president'] !== null) {
            $presidentPayload = array_merge(
                (new UtilisateurResource($status['president']))->resolve($request),
                ['en_attente_activation' => $status['en_attente_activation']],
            );
        }

        return response()->json([
            'initialized' => $status['initialized'],
            'en_attente_activation' => $status['en_attente_activation'],
            'president' => $presidentPayload,
        ], 200);
    }

    public function storeInitialPresident(StoreInitialPresidentRequest $request): JsonResponse
    {
        Gate::authorize('createInitialPresident', Utilisateur::class);

        $result = $this->adminService->createInitialPresident($request->validated());

        $presidentPayload = array_merge(
            (new UtilisateurResource($result['president']))->resolve($request),
            ['en_attente_activation' => $result['en_attente_activation']],
        );

        return response()->json([
            'message' => 'Le compte initial de la Présidente a été créé. Un lien d’activation a été envoyé par e-mail.',
            'initialized' => true,
            'en_attente_activation' => true,
            'president' => $presidentPayload,
        ], 201);
    }

    public function listPresidentCandidates(Request $request): JsonResponse
    {
        Gate::authorize('changePresident', Utilisateur::class);

        $candidates = $this->adminService->listEligiblePresidentCandidates(
            search: $request->query('search'),
        );

        return response()->json([
            'candidats' => UtilisateurResource::collection($candidates)->resolve($request),
            'total' => $candidates->count(),
        ], 200);
    }

    public function changePresident(ChangePresidentRequest $request): JsonResponse
    {
        Gate::authorize('changePresident', Utilisateur::class);

        $validated = $request->validated();
        $result = $this->adminService->changePresident(
            newPresidentId: (int) $validated['nouveau_president_id'],
        );

        $former = $result['ancien_president'];
        $current = $result['nouveau_president'];

        return response()->json([
            'message' => "La présidence a été transférée à {$current->prenom} {$current->nom}. L’accès de {$former->prenom} {$former->nom} a été définitivement désactivé.",
            'ancien_president' => (new UtilisateurResource($former))->resolve($request),
            'nouveau_president' => array_merge(
                (new UtilisateurResource($current))->resolve($request),
                ['en_attente_activation' => $this->adminService->hasPendingActivationToken($current->email)],
            ),
        ], 200);
    }

    public function listBoardAccess(Request $request): JsonResponse
    {
        Gate::authorize('viewAdminAccess', Utilisateur::class);

        $result = $this->adminService->listBoardAccounts();
        $pendingEmails = $result['pending_emails'];

        $comptes = $result['comptes']->map(function (Utilisateur $compte) use ($request, $pendingEmails): array {
            return array_merge(
                (new UtilisateurResource($compte))->resolve($request),
                [
                    'en_attente_activation' => isset($pendingEmails[mb_strtolower($compte->email)]),
                ],
            );
        })->values()->all();

        return response()->json([
            'comptes' => $comptes,
            'counts' => $result['counts'],
        ], 200);
    }

    public function deactivateBoardAccess(Request $request, Utilisateur $utilisateur): JsonResponse
    {
        Gate::authorize('viewAdminAccess', Utilisateur::class);

        if (! Gate::allows('manageBoardAccess', $utilisateur)) {
            return response()->json([
                'message' => 'Seuls les comptes du bureau (Présidente, Secrétaire, Trésorier) peuvent être désactivés depuis l’espace Administration.',
                'code' => 'TARGET_ROLE_NOT_ALLOWED',
            ], 403);
        }

        $updated = $this->adminService->deactivateBoardAccount($utilisateur);

        return response()->json([
            'message' => "L’accès de {$updated->prenom} {$updated->nom} ({$updated->roleLabel()}) a été désactivé.",
            'compte' => array_merge(
                (new UtilisateurResource($updated))->resolve($request),
                ['en_attente_activation' => $this->adminService->hasPendingActivationToken($updated->email)],
            ),
        ], 200);
    }

    public function reactivateBoardAccess(Request $request, Utilisateur $utilisateur): JsonResponse
    {
        Gate::authorize('viewAdminAccess', Utilisateur::class);

        if (! Gate::allows('manageBoardAccess', $utilisateur)) {
            return response()->json([
                'message' => 'Seuls les comptes du bureau (Présidente, Secrétaire, Trésorier) peuvent être réactivés depuis l’espace Administration.',
                'code' => 'TARGET_ROLE_NOT_ALLOWED',
            ], 403);
        }

        $updated = $this->adminService->reactivateBoardAccount($utilisateur);

        return response()->json([
            'message' => "L’accès de {$updated->prenom} {$updated->nom} ({$updated->roleLabel()}) a été réactivé.",
            'compte' => array_merge(
                (new UtilisateurResource($updated))->resolve($request),
                ['en_attente_activation' => $this->adminService->hasPendingActivationToken($updated->email)],
            ),
        ], 200);
    }
}
