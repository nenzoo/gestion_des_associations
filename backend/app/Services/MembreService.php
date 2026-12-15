<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Exceptions\BusinessRuleException;
use App\Models\Inscription;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MembreService
{
    public function __construct(
        private readonly BoardRoleLockService $lockService,
    ) {}

    /**
     * @return array{
     *     membres: Collection<int, Utilisateur>,
     *     counts: array{active: int, revoked: int, inactive_board: int, total: int}
     * }
     */
    public function list(?string $statut = null, ?string $search = null): array
    {
        $baseQuery = Utilisateur::query()
            ->where('role', '!=', Role::ADMINISTRATEUR);

        $filteredQuery = clone $baseQuery;

        if ($statut !== null && $statut !== '' && $statut !== 'ALL') {
            $parsedStatut = StatutAdhesion::tryFrom($statut);
            if ($parsedStatut === null) {
                throw new BusinessRuleException(
                    message: 'Le statut de filtre demandé est invalide.',
                    errorCode: 'INVALID_STATUS_FILTER',
                    statusCode: 422,
                    field: 'statut',
                );
            }
            if ($parsedStatut === StatutAdhesion::ACTIVE) {
                $filteredQuery
                    ->where('statut_adhesion', StatutAdhesion::ACTIVE)
                    ->where('compte_actif', true)
                    ->whereNull('date_fin_mandat');
            } else {
                $filteredQuery->where('statut_adhesion', $parsedStatut);
            }
        }

        $cleanSearch = trim((string) $search);
        if ($cleanSearch !== '') {
            $like = '%'.mb_strtolower($cleanSearch).'%';
            $filteredQuery->where(function ($subQuery) use ($like): void {
                $subQuery->whereRaw('LOWER(nom) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(prenom) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(email_personnel, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(numero_etudiant, \'\')) LIKE ?', [$like]);
            });
        }

        $membres = $filteredQuery
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $activeCount = (clone $baseQuery)
            ->where('statut_adhesion', StatutAdhesion::ACTIVE)
            ->where('compte_actif', true)
            ->whereNull('date_fin_mandat')
            ->count();
        $revokedCount = (clone $baseQuery)
            ->where('statut_adhesion', StatutAdhesion::REVOQUEE)
            ->count();
        $inactiveBoardCount = (clone $baseQuery)
            ->where(function ($subQuery): void {
                $subQuery->where('compte_actif', false)
                    ->orWhereNotNull('date_fin_mandat');
            })
            ->count();
        $totalCount = (clone $baseQuery)->count();

        return [
            'membres' => $membres,
            'counts' => [
                'active' => $activeCount,
                'revoked' => $revokedCount,
                'inactive_board' => $inactiveBoardCount,
                'total' => $totalCount,
            ],
        ];
    }

    /**
     * @return array{membre: Utilisateur, cancelled_inscriptions_count: int}
     */
    public function revoke(Utilisateur $membre, string $motif): array
    {
        $cleanMotif = trim($motif);
        if ($cleanMotif === '') {
            throw new BusinessRuleException(
                message: 'Le motif de la révocation est obligatoire.',
                errorCode: 'MISSING_REVOCATION_REASON',
                statusCode: 422,
                field: 'motif_revocation',
            );
        }

        return $this->lockService->runWithLock(function () use ($membre, $cleanMotif): array {
            return DB::transaction(function () use ($membre, $cleanMotif): array {
                /** @var Utilisateur $lockedMembre */
                $lockedMembre = Utilisateur::query()
                    ->whereKey($membre->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedMembre->isOrdinaryMember()) {
                    throw new BusinessRuleException(
                        message: 'Les comptes du bureau (Présidence, Secrétariat, Trésorerie) et administrateurs ne peuvent pas être révoqués via cette action.',
                        errorCode: 'BOARD_MEMBER_PROTECTED',
                        statusCode: 403,
                    );
                }

                if ($lockedMembre->isRevoked()) {
                    throw new BusinessRuleException(
                        message: 'Ce membre est déjà révoqué.',
                        errorCode: 'ALREADY_REVOKED',
                        statusCode: 409,
                    );
                }

                $lockedMembre->forceFill([
                    'statut_adhesion' => StatutAdhesion::REVOQUEE,
                    'motif_revocation' => $cleanMotif,
                    'date_revocation' => now(),
                    'remember_token' => null,
                ])->save();

                $cancelledCount = Inscription::query()
                    ->where('utilisateur_id', $lockedMembre->id)
                    ->whereIn('statut', StatutInscription::seatOccupyingValues())
                    ->whereHas('evenement', function ($query): void {
                        $query->where('statut', StatutEvenement::A_VENIR)
                            ->where('date_evenement', '>', now());
                    })
                    ->update([
                        'statut' => StatutInscription::ANNULEE->value,
                        'date_expiration_paiement' => null,
                        'updated_at' => now(),
                    ]);

                $this->lockService->invalidateUserSessions($lockedMembre);

                return [
                    'membre' => $lockedMembre->fresh(),
                    'cancelled_inscriptions_count' => $cancelledCount,
                ];
            });
        });
    }

    public function reactivate(Utilisateur $membre): Utilisateur
    {
        return DB::transaction(function () use ($membre): Utilisateur {
            /** @var Utilisateur $lockedMembre */
            $lockedMembre = Utilisateur::query()
                ->whereKey($membre->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedMembre->isOrdinaryMember()) {
                throw new BusinessRuleException(
                    message: 'Seuls les membres ordinaires révoqués peuvent être réactivés via cette action.',
                    errorCode: 'BOARD_MEMBER_PROTECTED',
                    statusCode: 403,
                );
            }

            if (! $lockedMembre->isRevoked()) {
                throw new BusinessRuleException(
                    message: 'Ce membre dispose déjà d’une adhésion active.',
                    errorCode: 'NOT_REVOKED',
                    statusCode: 409,
                );
            }

            // Conserve strictement motif_revocation et date_revocation
            $lockedMembre->update([
                'statut_adhesion' => StatutAdhesion::ACTIVE,
            ]);

            return $lockedMembre->fresh();
        });
    }
}
