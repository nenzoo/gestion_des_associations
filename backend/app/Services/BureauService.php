<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Exceptions\BusinessRuleException;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BureauService
{
    public function __construct(
        private readonly BoardRoleLockService $lockService,
        private readonly InstitutionalEmailService $institutionalEmailService,
    ) {}

    /**
     * Retourne les titulaires actuels des postes Secrétaire et Trésorier
     * ainsi que les candidats étudiants actifs et activés éligibles.
     *
     * @return array{
     *     secretaire: ?Utilisateur,
     *     tresorier: ?Utilisateur,
     *     candidats: Collection<int, Utilisateur>
     * }
     */
    public function overview(?string $search = null): array
    {
        $secretaire = Utilisateur::query()
            ->where('role', Role::SECRETAIRE)
            ->orderByDesc('compte_actif')
            ->orderByDesc('id')
            ->first();

        $tresorier = Utilisateur::query()
            ->where('role', Role::TRESORIER)
            ->orderByDesc('compte_actif')
            ->orderByDesc('id')
            ->first();

        $candidatesQuery = Utilisateur::query()
            ->where('role', Role::ETUDIANT)
            ->where('statut_adhesion', StatutAdhesion::ACTIVE)
            ->where('compte_actif', true)
            ->whereNull('date_fin_mandat');

        if (Schema::hasTable('password_reset_tokens')) {
            $candidatesQuery->whereNotExists(function ($subQuery): void {
                $subQuery->select(DB::raw(1))
                    ->from('password_reset_tokens')
                    ->whereRaw('LOWER(password_reset_tokens.email) = LOWER(utilisateurs.email)');
            });
        }

        $cleanSearch = trim((string) $search);
        if ($cleanSearch !== '') {
            $like = '%'.mb_strtolower($cleanSearch).'%';
            $candidatesQuery->where(function ($subQuery) use ($like): void {
                $subQuery->whereRaw('LOWER(nom) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(prenom) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(email_personnel, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(numero_etudiant, \'\')) LIKE ?', [$like]);
            });
        }

        return [
            'secretaire' => $secretaire,
            'tresorier' => $tresorier,
            'candidats' => $candidatesQuery
                ->orderBy('nom')
                ->orderBy('prenom')
                ->orderBy('id')
                ->get(),
        ];
    }

    /**
     * Nomme ou remplace le Secrétaire ou le Trésorier sous verrou MySQL partagé.
     *
     * @return array{
     *     role: Role,
     *     ancien_titulaire: ?Utilisateur,
     *     nouveau_titulaire: Utilisateur
     * }
     */
    public function assignRole(Utilisateur $president, Role $targetRole, int $candidateId): array
    {
        if (! in_array($targetRole, [Role::SECRETAIRE, Role::TRESORIER], true)) {
            throw new BusinessRuleException(
                message: 'Seuls les postes Secrétaire et Trésorier peuvent être attribués depuis la gestion du bureau.',
                errorCode: 'INVALID_BUREAU_ROLE',
                statusCode: 422,
                field: 'role',
            );
        }

        return $this->lockService->runWithLock(function () use ($president, $targetRole, $candidateId): array {
            return DB::transaction(function () use ($president, $targetRole, $candidateId): array {
                /** @var Utilisateur $lockedPresident */
                $lockedPresident = Utilisateur::query()
                    ->whereKey($president->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedPresident->role !== Role::PRESIDENT || ! $lockedPresident->isActiveMember() || $lockedPresident->hasEndedMandate()) {
                    throw new BusinessRuleException(
                        message: 'Seule la Présidente active peut nommer ou remplacer un membre du bureau.',
                        errorCode: 'FORBIDDEN_ROLE',
                        statusCode: 403,
                    );
                }

                if ($candidateId === $lockedPresident->id) {
                    throw new BusinessRuleException(
                        message: 'La Présidente ne peut pas se nommer elle-même Secrétaire ou Trésorier.',
                        errorCode: 'CANNOT_ASSIGN_SELF',
                        statusCode: 422,
                        field: 'utilisateur_id',
                    );
                }

                /** @var ?Utilisateur $lockedCandidate */
                $lockedCandidate = Utilisateur::query()
                    ->whereKey($candidateId)
                    ->lockForUpdate()
                    ->first();

                if ($lockedCandidate === null) {
                    throw new BusinessRuleException(
                        message: 'Le membre sélectionné est introuvable.',
                        errorCode: 'CANDIDATE_NOT_FOUND',
                        statusCode: 404,
                        field: 'utilisateur_id',
                    );
                }

                $this->lockService->assertEligibleStudentCandidate($lockedCandidate);

                $currentHolders = Utilisateur::query()
                    ->where('role', $targetRole)
                    ->lockForUpdate()
                    ->orderByDesc('id')
                    ->get();

                $officeEmail = $this->institutionalEmailService->emailForRole($targetRole);

                /** @var ?Utilisateur $primaryPrevious */
                $primaryPrevious = $currentHolders->first();

                // 1. Libérer l'adresse institutionnelle en restaurant l'adresse personnelle de l'ancien titulaire
                foreach ($currentHolders as $previousHolder) {
                    $restoredEmail = $previousHolder->email_personnel !== null && trim($previousHolder->email_personnel) !== ''
                        ? mb_strtolower(trim($previousHolder->email_personnel))
                        : mb_strtolower(trim($previousHolder->email));

                    if ($restoredEmail === '' || $restoredEmail === $officeEmail) {
                        $restoredEmail = "ancien-bureau-{$previousHolder->id}@archive.uiz.local";
                    }

                    $previousHolder->forceFill([
                        'role' => Role::ETUDIANT,
                        'email' => $restoredEmail,
                        'email_personnel' => null,
                        'statut_adhesion' => StatutAdhesion::ACTIVE,
                        'compte_actif' => true,
                        'date_fin_mandat' => null,
                        'remember_token' => null,
                    ])->save();

                    $this->lockService->invalidateUserSessions($previousHolder);

                    if ($officeEmail !== null && Schema::hasTable('password_reset_tokens')) {
                        DB::table('password_reset_tokens')
                            ->where('email', $officeEmail)
                            ->delete();
                    }
                }

                // 2. Promouvoir le candidat existant : conserve son adresse personnelle et reçoit l'adresse du poste en login
                $candidatePersonalEmail = $lockedCandidate->personalEmail();
                $lockedCandidate->forceFill([
                    'role' => $targetRole,
                    'email_personnel' => $candidatePersonalEmail,
                    'email' => $officeEmail ?? $candidatePersonalEmail,
                    'statut_adhesion' => StatutAdhesion::ACTIVE,
                    'compte_actif' => true,
                    'date_fin_mandat' => null,
                    'remember_token' => null,
                ])->save();

                $this->lockService->invalidateUserSessions($lockedCandidate);

                return [
                    'role' => $targetRole,
                    'ancien_titulaire' => $primaryPrevious?->fresh(),
                    'nouveau_titulaire' => $lockedCandidate->fresh(),
                ];
            });
        });
    }
}
