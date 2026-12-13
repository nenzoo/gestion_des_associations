<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Exceptions\BusinessRuleException;
use App\Models\Utilisateur;
use App\Notifications\InitialPresidentActivationNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminService
{
    public function __construct(
        private readonly BoardRoleLockService $lockService,
        private readonly InstitutionalEmailService $institutionalEmailService,
    ) {}

    /**
     * Retourne toujours le président actuel (non terminé en priorité), jamais un ancien président désactivé.
     *
     * @return array{
     *     initialized: bool,
     *     president: ?Utilisateur,
     *     en_attente_activation: bool
     * }
     */
    public function getInitialPresidentStatus(): array
    {
        $hasAnyPresident = Utilisateur::query()
            ->where('role', Role::PRESIDENT)
            ->exists();

        $currentPresident = Utilisateur::query()
            ->where('role', Role::PRESIDENT)
            ->whereNull('date_fin_mandat')
            ->orderByDesc('compte_actif')
            ->orderByDesc('id')
            ->first();

        if ($currentPresident === null && $hasAnyPresident) {
            $currentPresident = Utilisateur::query()
                ->where('role', Role::PRESIDENT)
                ->orderByDesc('id')
                ->first();
        }

        $pendingActivation = $currentPresident !== null
            && $this->lockService->hasPendingActivationToken($currentPresident->email);

        return [
            'initialized' => $hasAnyPresident,
            'president' => $currentPresident,
            'en_attente_activation' => $pendingActivation,
        ];
    }

    /**
     * Crée le compte initial unique de la Présidente sous verrou MySQL partagé.
     *
     * @param  array<string, mixed>  $data
     * @return array{president: Utilisateur, en_attente_activation: bool}
     */
    public function createInitialPresident(array $data): array
    {
        $result = $this->lockService->runWithLock(function () use ($data): array {
            return DB::transaction(function () use ($data): array {
                $existingPresident = Utilisateur::query()
                    ->where('role', Role::PRESIDENT)
                    ->lockForUpdate()
                    ->first();

                if ($existingPresident !== null) {
                    throw new BusinessRuleException(
                        message: 'Un compte Présidente initial existe déjà.',
                        errorCode: 'PRESIDENT_ALREADY_EXISTS',
                        statusCode: 409,
                    );
                }

                $personalEmail = mb_strtolower(trim((string) $data['email']));
                $institutionalEmail = $this->institutionalEmailService->emailForRole(Role::PRESIDENT);
                $numeroEtudiant = isset($data['numero_etudiant']) && trim((string) $data['numero_etudiant']) !== ''
                    ? trim((string) $data['numero_etudiant'])
                    : null;

                if ($this->institutionalEmailService->isReservedInstitutionalEmail($personalEmail)) {
                    throw new BusinessRuleException(
                        message: 'Renseignez l’adresse e-mail personnelle de la Présidente ; l’adresse institutionnelle president@uiz.ma lui est attribuée automatiquement pour la connexion.',
                        errorCode: 'RESERVED_INSTITUTIONAL_EMAIL',
                        statusCode: 422,
                        field: 'email',
                    );
                }

                if (
                    Utilisateur::query()
                        ->where('email', $personalEmail)
                        ->orWhere('email_personnel', $personalEmail)
                        ->exists()
                ) {
                    throw new BusinessRuleException(
                        message: 'Cette adresse e-mail est déjà associée à un compte existant.',
                        errorCode: 'EMAIL_ALREADY_EXISTS',
                        statusCode: 409,
                        field: 'email',
                    );
                }

                if (
                    $institutionalEmail !== null
                    && Utilisateur::query()->where('email', $institutionalEmail)->exists()
                ) {
                    throw new BusinessRuleException(
                        message: 'L’adresse institutionnelle de la présidence est déjà attribuée à un autre compte.',
                        errorCode: 'PRESIDENT_ALREADY_EXISTS',
                        statusCode: 409,
                    );
                }

                if ($numeroEtudiant !== null && Utilisateur::query()->where('numero_etudiant', $numeroEtudiant)->exists()) {
                    throw new BusinessRuleException(
                        message: 'Ce numéro étudiant est déjà associé à un compte existant.',
                        errorCode: 'STUDENT_NUMBER_ALREADY_EXISTS',
                        statusCode: 409,
                        field: 'numero_etudiant',
                    );
                }

                $president = Utilisateur::query()->create([
                    'nom' => trim((string) $data['nom']),
                    'prenom' => trim((string) $data['prenom']),
                    'email' => $institutionalEmail ?? $personalEmail,
                    'email_personnel' => $personalEmail,
                    'mot_de_passe' => Str::password(32),
                    'telephone' => isset($data['telephone']) && trim((string) $data['telephone']) !== ''
                        ? trim((string) $data['telephone'])
                        : null,
                    'numero_etudiant' => $numeroEtudiant,
                    'role' => Role::PRESIDENT,
                    'statut_adhesion' => StatutAdhesion::ACTIVE,
                    'compte_actif' => true,
                    'date_fin_mandat' => null,
                    'demande_adhesion_id' => null,
                ]);

                $activationToken = Password::broker()->createToken($president);

                return [
                    'president' => $president->fresh(),
                    'activation_token' => $activationToken,
                ];
            });
        });

        $result['president']->notify(
            new InitialPresidentActivationNotification($result['activation_token'])
        );

        return [
            'president' => $result['president'],
            'en_attente_activation' => true,
        ];
    }

    /**
     * Liste les membres étudiants éligibles pour reprendre la présidence :
     * role = ETUDIANT, statut_adhesion = ACTIVE, compte_actif = true, compte activé (sans token en attente).
     *
     * @return Collection<int, Utilisateur>
     */
    public function listEligiblePresidentCandidates(?string $search = null): Collection
    {
        $query = Utilisateur::query()
            ->where('role', Role::ETUDIANT)
            ->where('statut_adhesion', StatutAdhesion::ACTIVE)
            ->where('compte_actif', true)
            ->whereNull('date_fin_mandat');

        if (Schema::hasTable('password_reset_tokens')) {
            $query->whereNotExists(function ($subQuery): void {
                $subQuery->select(DB::raw(1))
                    ->from('password_reset_tokens')
                    ->whereRaw('LOWER(password_reset_tokens.email) = LOWER(utilisateurs.email)');
            });
        }

        $cleanSearch = trim((string) $search);
        if ($cleanSearch !== '') {
            $like = '%'.mb_strtolower($cleanSearch).'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery->whereRaw('LOWER(nom) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(prenom) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(email_personnel, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(numero_etudiant, \'\')) LIKE ?', [$like]);
            });
        }

        return $query
            ->orderBy('nom')
            ->orderBy('prenom')
            ->orderBy('id')
            ->get();
    }

    /**
     * Transfère la présidence vers un étudiant actif existant :
     * - L'ancien président conserve son rôle PRESIDENT, son statut ACTIVE et son historique,
     *   mais son mandat est terminé (compte_actif = false, date_fin_mandat = now()) et ses sessions sont purgées.
     * - Le candidat existant est promu à PRESIDENT (aucun compte créé, secrétaire/trésorier inchangés).
     *
     * @return array{ancien_president: Utilisateur, nouveau_president: Utilisateur}
     */
    public function changePresident(int $newPresidentId): array
    {
        return $this->lockService->runWithLock(function () use ($newPresidentId): array {
            return DB::transaction(function () use ($newPresidentId): array {
                $currentPresidents = Utilisateur::query()
                    ->where('role', Role::PRESIDENT)
                    ->whereNull('date_fin_mandat')
                    ->lockForUpdate()
                    ->orderByDesc('compte_actif')
                    ->orderByDesc('id')
                    ->get();

                if ($currentPresidents->isEmpty()) {
                    throw new BusinessRuleException(
                        message: 'Aucun compte Présidente actuel n’est initialisé. Créez d’abord le compte initial de la Présidente.',
                        errorCode: 'PRESIDENT_NOT_INITIALIZED',
                        statusCode: 409,
                    );
                }

                /** @var ?Utilisateur $lockedCandidate */
                $lockedCandidate = Utilisateur::query()
                    ->whereKey($newPresidentId)
                    ->lockForUpdate()
                    ->first();

                if ($lockedCandidate === null) {
                    throw new BusinessRuleException(
                        message: 'Le membre sélectionné est introuvable.',
                        errorCode: 'CANDIDATE_NOT_FOUND',
                        statusCode: 404,
                        field: 'nouveau_president_id',
                    );
                }

                try {
                    $this->lockService->assertEligibleStudentCandidate($lockedCandidate);
                } catch (BusinessRuleException $e) {
                    throw new BusinessRuleException(
                        message: $e->getMessage(),
                        errorCode: $e->errorCode,
                        statusCode: $e->statusCode,
                        field: 'nouveau_president_id',
                    );
                }

                $endedAt = now();
                $presidentEmail = $this->institutionalEmailService->emailForRole(Role::PRESIDENT);
                /** @var Utilisateur $primaryFormer */
                $primaryFormer = $currentPresidents->first();

                // 1. Restaurer l'adresse personnelle de l'ancien président AVANT d'attribuer president@uiz.ma au nouveau
                foreach ($currentPresidents as $formerPresident) {
                    $restoredEmail = $this->resolveRestoredPersonalEmail(
                        $formerPresident,
                        $presidentEmail,
                        'ancien-president'
                    );

                    $formerPresident->forceFill([
                        'email' => $restoredEmail,
                        'email_personnel' => $restoredEmail,
                        'compte_actif' => false,
                        'date_fin_mandat' => $endedAt,
                        'remember_token' => null,
                    ])->save();

                    $this->lockService->invalidateUserSessions($formerPresident);

                    if ($presidentEmail !== null && Schema::hasTable('password_reset_tokens')) {
                        DB::table('password_reset_tokens')
                            ->whereIn('email', [$presidentEmail, $restoredEmail])
                            ->delete();
                    }
                }

                // 2. Promouvoir le candidat existant : conserve son adresse personnelle et reçoit president@uiz.ma en login
                $candidatePersonalEmail = $lockedCandidate->personalEmail();
                $lockedCandidate->forceFill([
                    'role' => Role::PRESIDENT,
                    'email_personnel' => $candidatePersonalEmail,
                    'email' => $presidentEmail ?? $candidatePersonalEmail,
                    'statut_adhesion' => StatutAdhesion::ACTIVE,
                    'compte_actif' => true,
                    'date_fin_mandat' => null,
                    'remember_token' => null,
                ])->save();

                $this->lockService->invalidateUserSessions($lockedCandidate);

                return [
                    'ancien_president' => $primaryFormer->fresh(),
                    'nouveau_president' => $lockedCandidate->fresh(),
                ];
            });
        });
    }

    /**
     * Liste uniquement les comptes du bureau (PRESIDENT, SECRETAIRE, TRESORIER),
     * en distinguant les titulaires actuels des anciens présidents dont le mandat est terminé.
     *
     * @return array{
     *     comptes: Collection<int, Utilisateur>,
     *     pending_emails: array<string, bool>,
     *     counts: array{active: int, disabled: int, former: int, total: int}
     * }
     */
    public function listBoardAccounts(): array
    {
        $roleOrder = [
            Role::PRESIDENT->value => 1,
            Role::SECRETAIRE->value => 2,
            Role::TRESORIER->value => 3,
        ];

        $comptes = Utilisateur::query()
            ->whereIn('role', array_keys($roleOrder))
            ->orderBy('id')
            ->get()
            ->sortBy(function (Utilisateur $u) use ($roleOrder): array {
                // Les anciens présidents (mandat terminé) apparaissent en fin de liste
                $mandateGroup = $u->hasEndedMandate() ? 2 : 1;

                return [$mandateGroup, $roleOrder[$u->role->value] ?? 99, $u->id];
            })
            ->values();

        $pendingEmails = [];
        if ($comptes->isNotEmpty() && Schema::hasTable('password_reset_tokens')) {
            $emails = $comptes->pluck('email')->all();
            $rows = DB::table('password_reset_tokens')
                ->whereIn('email', $emails)
                ->pluck('email')
                ->all();
            foreach ($rows as $mail) {
                $pendingEmails[mb_strtolower((string) $mail)] = true;
            }
        }

        $formerCount = $comptes->filter(fn (Utilisateur $u): bool => $u->isFormerPresident())->count();
        $activeCount = $comptes->filter(fn (Utilisateur $u): bool => $u->isAccountActive())->count();
        $disabledCount = $comptes->filter(
            fn (Utilisateur $u): bool => ! $u->isAccountActive() && ! $u->isFormerPresident()
        )->count();

        return [
            'comptes' => $comptes,
            'pending_emails' => $pendingEmails,
            'counts' => [
                'active' => $activeCount,
                'disabled' => $disabledCount,
                'former' => $formerCount,
                'total' => $comptes->count(),
            ],
        ];
    }

    public function deactivateBoardAccount(Utilisateur $target): Utilisateur
    {
        return $this->lockService->runWithLock(function () use ($target): Utilisateur {
            return DB::transaction(function () use ($target): Utilisateur {
                /** @var Utilisateur $locked */
                $locked = Utilisateur::query()
                    ->whereKey($target->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->isBoardMember()) {
                    throw new BusinessRuleException(
                        message: 'Seuls les comptes du bureau (Présidente, Secrétaire, Trésorier) peuvent être désactivés depuis l’espace Administration.',
                        errorCode: 'TARGET_ROLE_NOT_ALLOWED',
                        statusCode: 403,
                    );
                }

                if ($locked->isFormerPresident()) {
                    throw new BusinessRuleException(
                        message: 'Le mandat de cet ancien président est déjà terminé et son accès est définitivement désactivé.',
                        errorCode: 'MANDATE_ENDED',
                        statusCode: 409,
                    );
                }

                if (! $locked->isAccountActive()) {
                    throw new BusinessRuleException(
                        message: 'Ce compte du bureau est déjà désactivé.',
                        errorCode: 'ALREADY_DISABLED',
                        statusCode: 409,
                    );
                }

                // Désactivation temporaire indépendante de statut_adhesion et date_fin_mandat
                $locked->forceFill([
                    'compte_actif' => false,
                    'remember_token' => null,
                ])->save();

                $this->lockService->invalidateUserSessions($locked);

                return $locked->fresh();
            });
        });
    }

    public function reactivateBoardAccount(Utilisateur $target): Utilisateur
    {
        return $this->lockService->runWithLock(function () use ($target): Utilisateur {
            return DB::transaction(function () use ($target): Utilisateur {
                /** @var Utilisateur $locked */
                $locked = Utilisateur::query()
                    ->whereKey($target->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->isBoardMember()) {
                    throw new BusinessRuleException(
                        message: 'Seuls les comptes du bureau (Présidente, Secrétaire, Trésorier) peuvent être réactivés depuis l’espace Administration.',
                        errorCode: 'TARGET_ROLE_NOT_ALLOWED',
                        statusCode: 403,
                    );
                }

                if ($locked->isFormerPresident()) {
                    throw new BusinessRuleException(
                        message: 'Impossible de réactiver cet ancien président : son mandat est terminé.',
                        errorCode: 'MANDATE_ENDED',
                        statusCode: 409,
                    );
                }

                if ($locked->isAccountActive()) {
                    throw new BusinessRuleException(
                        message: 'Ce compte du bureau est déjà actif.',
                        errorCode: 'ALREADY_ACTIVE',
                        statusCode: 409,
                    );
                }

                if ($locked->role === Role::PRESIDENT) {
                    $otherActivePresident = Utilisateur::query()
                        ->where('role', Role::PRESIDENT)
                        ->where('compte_actif', true)
                        ->whereNull('date_fin_mandat')
                        ->where('id', '!=', $locked->id)
                        ->lockForUpdate()
                        ->exists();

                    if ($otherActivePresident) {
                        throw new BusinessRuleException(
                            message: 'Un autre compte Présidente est déjà actif. Il ne peut y avoir qu’un seul président actif simultanément.',
                            errorCode: 'ACTIVE_PRESIDENT_ALREADY_EXISTS',
                            statusCode: 409,
                        );
                    }
                }

                $locked->forceFill([
                    'compte_actif' => true,
                ])->save();

                return $locked->fresh();
            });
        });
    }

    public function hasPendingActivationToken(string $email): bool
    {
        return $this->lockService->hasPendingActivationToken($email);
    }

    private function resolveRestoredPersonalEmail(
        Utilisateur $user,
        ?string $institutionalEmail,
        string $archivePrefix,
    ): string {
        $candidate = $user->email_personnel !== null && trim($user->email_personnel) !== ''
            ? mb_strtolower(trim($user->email_personnel))
            : mb_strtolower(trim($user->email));

        if ($candidate !== '' && $candidate !== $institutionalEmail) {
            return $candidate;
        }

        return "{$archivePrefix}-{$user->id}@archive.uiz.local";
    }
}
