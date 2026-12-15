<?php

namespace App\Services;

use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Exceptions\BusinessRuleException;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\OperationFinanciere;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class InscriptionService
{
    public const PENDING_PAYMENT_MESSAGE = 'Votre demande d’inscription est enregistrée. Votre place est réservée temporairement pendant 24 heures. Veuillez effectuer le paiement auprès du Trésorier pour confirmer votre participation.';

    public function __construct(
        private readonly TresorerieService $tresorerieService,
    ) {}

    /**
     * Expire automatiquement toutes les demandes EN_ATTENTE_PAIEMENT dont la date limite est dépassée.
     * Utilisable à la demande (avant tout calcul de capacité ou lecture) et via le Scheduler Laravel.
     */
    public static function expireStalePendingRequests(?int $evenementId = null): int
    {
        $query = Inscription::query()
            ->where('statut', StatutInscription::EN_ATTENTE_PAIEMENT->value)
            ->whereNotNull('date_expiration_paiement')
            ->where('date_expiration_paiement', '<=', now());

        if ($evenementId !== null) {
            $query->where('evenement_id', $evenementId);
        }

        return $query->update([
            'statut' => StatutInscription::EXPIREE->value,
            'updated_at' => now(),
        ]);
    }

    /**
     * Retourne les inscriptions de l'étudiant connecté (confirmées, en attente de paiement,
     * expirées et annulées) ainsi que les événements ouverts proposés en suggestion.
     *
     * @return array{
     *     inscriptions: Collection<int, Inscription>,
     *     suggestions: Collection<int, Evenement>,
     *     confirmed_count: int,
     *     pending_count: int
     * }
     */
    public function listForStudent(Utilisateur $etudiant): array
    {
        self::expireStalePendingRequests();

        $inscriptions = Inscription::query()
            ->where('utilisateur_id', $etudiant->id)
            ->whereHas('evenement', function ($query): void {
                $query->where('statut', '!=', StatutEvenement::BROUILLON);
            })
            ->with([
                'confirmePar',
                'operationFinanciere',
                'evenement' => function ($query): void {
                    $query->withCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']);
                },
            ])
            ->get()
            ->sortBy(fn (Inscription $ins) => $ins->evenement?->date_evenement?->timestamp ?? 0)
            ->values();

        $occupiedEventIds = [];
        $confirmedCount = 0;
        $pendingCount = 0;

        foreach ($inscriptions as $inscription) {
            $isConfirmed = $inscription->isConfirmed();
            $isPending = $inscription->isPendingPayment();

            if ($isConfirmed) {
                $confirmedCount++;
                $occupiedEventIds[] = $inscription->evenement_id;
            } elseif ($isPending) {
                $pendingCount++;
                $occupiedEventIds[] = $inscription->evenement_id;
            }

            if ($inscription->evenement !== null) {
                $inscription->evenement->setAttribute('viewer_is_registered', $isConfirmed);
                $inscription->evenement->setAttribute('viewer_is_pending_payment', $isPending);
                $inscription->evenement->setAttribute('viewer_registration_status', $inscription->statut->value);
            }
        }

        $suggestions = Evenement::query()
            ->withCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions'])
            ->where('statut', StatutEvenement::A_VENIR)
            ->where('date_evenement', '>', now())
            ->when(
                count($occupiedEventIds) > 0,
                fn ($query) => $query->whereNotIn('id', $occupiedEventIds)
            )
            ->orderBy('date_evenement', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->filter(function (Evenement $evt): bool {
                $occupied = ((int) $evt->active_inscriptions_count) + ((int) $evt->pending_payment_inscriptions_count);

                return $occupied < $evt->capacite_max;
            })
            ->values();

        foreach ($suggestions as $evt) {
            $evt->setAttribute('viewer_is_registered', false);
            $evt->setAttribute('viewer_is_pending_payment', false);
            $evt->setAttribute('viewer_registration_status', null);
        }

        return [
            'inscriptions' => $inscriptions,
            'suggestions' => $suggestions,
            'confirmed_count' => $confirmedCount,
            'pending_count' => $pendingCount,
        ];
    }

    /**
     * Inscrit l'étudiant connecté :
     * - Événement gratuit (tarif == 0) : confirmation immédiate (statut ACTIVE).
     * - Événement payant (tarif > 0) : création d'une demande EN_ATTENTE_PAIEMENT avec réservation 24 h.
     * Réactive atomiquement une ligne ANNULEE ou EXPIREE existante (UNIQUE(utilisateur_id, evenement_id)).
     *
     * @return array{inscription: Inscription, evenement: Evenement, reactivated: bool, requires_payment: bool}
     */
    public function register(Utilisateur $etudiant, Evenement $evenement): array
    {
        return DB::transaction(function () use ($etudiant, $evenement): array {
            /** @var Evenement $lockedEvent */
            $lockedEvent = Evenement::query()
                ->whereKey($evenement->id)
                ->lockForUpdate()
                ->firstOrFail();

            self::expireStalePendingRequests($lockedEvent->id);

            if ($lockedEvent->isDraft()) {
                throw new BusinessRuleException(
                    message: 'Cet événement n’est pas encore publié.',
                    errorCode: 'EVENT_NOT_PUBLISHED',
                    statusCode: 422,
                );
            }

            if ($lockedEvent->isCancelled()) {
                throw new BusinessRuleException(
                    message: 'Cet événement est annulé, les inscriptions sont fermées.',
                    errorCode: 'EVENT_CANCELLED',
                    statusCode: 422,
                );
            }

            if ($lockedEvent->isPast()) {
                throw new BusinessRuleException(
                    message: 'Cet événement est terminé, les inscriptions sont fermées.',
                    errorCode: 'EVENT_PAST',
                    statusCode: 422,
                );
            }

            /** @var Inscription|null $existing */
            $existing = Inscription::query()
                ->where('utilisateur_id', $etudiant->id)
                ->where('evenement_id', $lockedEvent->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->isConfirmed()) {
                throw new BusinessRuleException(
                    message: 'Tu es déjà inscrit(e) à cet événement.',
                    errorCode: 'ALREADY_REGISTERED',
                    statusCode: 409,
                );
            }

            if ($existing !== null && $existing->isPendingPayment()) {
                throw new BusinessRuleException(
                    message: 'Tu as déjà une demande d’inscription en attente de paiement pour cet événement.',
                    errorCode: 'PAYMENT_ALREADY_PENDING',
                    statusCode: 409,
                );
            }

            $occupiedCount = $lockedEvent->seatOccupyingInscriptions()->count();

            if ($occupiedCount >= $lockedEvent->capacite_max) {
                throw new BusinessRuleException(
                    message: 'Cet événement est complet.',
                    errorCode: 'EVENT_FULL',
                    statusCode: 409,
                );
            }

            $isPaid = $lockedEvent->isPaid();
            $tarifString = TresorerieService::centsToDecimalString($lockedEvent->tarifCents());
            $nextStatut = $isPaid
                ? StatutInscription::EN_ATTENTE_PAIEMENT
                : StatutInscription::ACTIVE;
            $expiration = $isPaid
                ? now()->addHours(Inscription::PAYMENT_RESERVATION_HOURS)
                : null;

            $reactivated = false;
            if ($existing !== null) {
                // Réactivation sur la même ligne (respect strict de UNIQUE(utilisateur_id, evenement_id))
                $existing->update([
                    'statut' => $nextStatut,
                    'date_inscription' => now(),
                    'montant_tarif' => $tarifString,
                    'date_expiration_paiement' => $expiration,
                    'date_confirmation_paiement' => null,
                    'confirme_par_utilisateur_id' => null,
                ]);
                $inscription = $existing->fresh();
                $reactivated = true;
            } else {
                $inscription = Inscription::create([
                    'date_inscription' => now(),
                    'statut' => $nextStatut,
                    'montant_tarif' => $tarifString,
                    'date_expiration_paiement' => $expiration,
                    'date_confirmation_paiement' => null,
                    'confirme_par_utilisateur_id' => null,
                    'utilisateur_id' => $etudiant->id,
                    'evenement_id' => $lockedEvent->id,
                ]);
            }

            $lockedEvent->loadCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']);
            $lockedEvent->setAttribute('viewer_is_registered', ! $isPaid);
            $lockedEvent->setAttribute('viewer_is_pending_payment', $isPaid);
            $lockedEvent->setAttribute('viewer_registration_status', $nextStatut->value);
            $inscription->setRelation('evenement', $lockedEvent);

            return [
                'inscription' => $inscription,
                'evenement' => $lockedEvent,
                'reactivated' => $reactivated,
                'requires_payment' => $isPaid,
            ];
        });
    }

    /**
     * Annule l'inscription confirmée ou la demande en attente de paiement de l'étudiant connecté.
     * - Demande EN_ATTENTE_PAIEMENT : annulable immédiatement, libère la place réservée.
     * - Inscription confirmée (ACTIVE / CONFIRME) : soumise à la règle des 24 h avant l'événement.
     *   Si une recette de trésorerie existe déjà, elle n'est JAMAIS supprimée ni modifiée automatiquement.
     *
     * @return array{inscription: Inscription, evenement: Evenement}
     */
    public function cancel(Utilisateur $etudiant, Evenement $evenement): array
    {
        return DB::transaction(function () use ($etudiant, $evenement): array {
            /** @var Evenement $lockedEvent */
            $lockedEvent = Evenement::query()
                ->whereKey($evenement->id)
                ->lockForUpdate()
                ->firstOrFail();

            self::expireStalePendingRequests($lockedEvent->id);

            if ($lockedEvent->isCancelled()) {
                throw new BusinessRuleException(
                    message: 'Cet événement est annulé, l’annulation d’inscription n’est plus disponible.',
                    errorCode: 'EVENT_CANCELLED',
                    statusCode: 422,
                );
            }

            if ($lockedEvent->isDraft() || $lockedEvent->isPast()) {
                throw new BusinessRuleException(
                    message: 'Cet événement est terminé, l’annulation d’inscription n’est plus disponible.',
                    errorCode: 'EVENT_PAST',
                    statusCode: 422,
                );
            }

            /** @var Inscription|null $existing */
            $existing = Inscription::query()
                ->where('utilisateur_id', $etudiant->id)
                ->where('evenement_id', $lockedEvent->id)
                ->lockForUpdate()
                ->first();

            if ($existing === null || (! $existing->isConfirmed() && ! $existing->isPendingPayment())) {
                throw new BusinessRuleException(
                    message: 'Aucune inscription active ou en attente de paiement trouvée pour cet événement.',
                    errorCode: 'REGISTRATION_NOT_FOUND',
                    statusCode: 404,
                );
            }

            if ($existing->isConfirmed() && $lockedEvent->isCancellationClosed()) {
                throw new BusinessRuleException(
                    message: 'Les annulations sont fermées à moins de 24 h du début de l’événement.',
                    errorCode: 'CANCELLATION_DEADLINE_PASSED',
                    statusCode: 422,
                );
            }

            $existing->update([
                'statut' => StatutInscription::ANNULEE,
                'date_expiration_paiement' => null,
            ]);

            $lockedEvent->loadCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']);
            $lockedEvent->setAttribute('viewer_is_registered', false);
            $lockedEvent->setAttribute('viewer_is_pending_payment', false);
            $lockedEvent->setAttribute('viewer_registration_status', StatutInscription::ANNULEE->value);

            $freshInscription = $existing->fresh(['confirmePar', 'operationFinanciere']);
            $freshInscription->setRelation('evenement', $lockedEvent);

            return [
                'inscription' => $freshInscription,
                'evenement' => $lockedEvent,
            ];
        });
    }

    /**
     * Liste les demandes et paiements d'inscriptions payantes pour l'espace Trésorier.
     *
     * @return array{
     *     inscriptions: Collection<int, Inscription>,
     *     counts: array{pending: int, confirmed: int, expired: int, cancelled: int, total: int}
     * }
     */
    public function listPaymentsForTreasury(?string $statut = null, ?string $search = null): array
    {
        self::expireStalePendingRequests();

        $baseQuery = Inscription::query()
            ->where(function ($query): void {
                $query->where('montant_tarif', '>', 0)
                    ->orWhereIn('statut', [
                        StatutInscription::EN_ATTENTE_PAIEMENT->value,
                        StatutInscription::CONFIRME->value,
                        StatutInscription::EXPIREE->value,
                    ]);
            });

        $counts = [
            'pending' => (clone $baseQuery)->where('statut', StatutInscription::EN_ATTENTE_PAIEMENT->value)->count(),
            'confirmed' => (clone $baseQuery)->where('statut', StatutInscription::CONFIRME->value)->count(),
            'expired' => (clone $baseQuery)->where('statut', StatutInscription::EXPIREE->value)->count(),
            'cancelled' => (clone $baseQuery)->where('statut', StatutInscription::ANNULEE->value)->count(),
            'total' => (clone $baseQuery)->count(),
        ];

        $filteredQuery = (clone $baseQuery)
            ->with([
                'utilisateur',
                'evenement' => fn ($q) => $q->withCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']),
                'confirmePar',
                'operationFinanciere',
            ]);

        $cleanStatut = strtoupper(trim((string) ($statut ?? '')));
        if (in_array($cleanStatut, [
            StatutInscription::EN_ATTENTE_PAIEMENT->value,
            StatutInscription::CONFIRME->value,
            StatutInscription::EXPIREE->value,
            StatutInscription::ANNULEE->value,
        ], true)) {
            $filteredQuery->where('statut', $cleanStatut);
        }

        $cleanSearch = trim((string) ($search ?? ''));
        if ($cleanSearch !== '') {
            $like = '%'.mb_strtolower($cleanSearch).'%';
            $filteredQuery->where(function ($subQuery) use ($like): void {
                $subQuery
                    ->whereHas('evenement', function ($eventQuery) use ($like): void {
                        $eventQuery->whereRaw('LOWER(titre) LIKE ?', [$like]);
                    })
                    ->orWhereHas('utilisateur', function ($userQuery) use ($like): void {
                        $userQuery
                            ->whereRaw('LOWER(nom) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(prenom) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(numero_etudiant, \'\')) LIKE ?', [$like]);
                    });
            });
        }

        $inscriptions = $filteredQuery
            ->orderByRaw("CASE WHEN statut = 'EN_ATTENTE_PAIEMENT' THEN 0 WHEN statut = 'CONFIRME' THEN 1 WHEN statut = 'EXPIREE' THEN 2 ELSE 3 END")
            ->orderByDesc('date_inscription')
            ->orderByDesc('id')
            ->get();

        return [
            'inscriptions' => $inscriptions,
            'counts' => $counts,
        ];
    }

    /**
     * Confirme le paiement physique d'une inscription EN_ATTENTE_PAIEMENT (TRESORIER exclusivement)
     * et crée atomiquement la recette correspondante en Trésorerie dans la même transaction SQL.
     *
     * @return array{inscription: Inscription, operation: OperationFinanciere, evenement: Evenement}
     */
    public function confirmPayment(Utilisateur $tresorier, Inscription $inscription): array
    {
        // Persister d'abord toute expiration déjà échue avant d'ouvrir la transaction (évite qu'un rollback n'annule le passage à EXPIREE)
        self::expireStalePendingRequests($inscription->evenement_id);

        return DB::transaction(function () use ($tresorier, $inscription): array {
            /** @var Evenement $lockedEvent */
            $lockedEvent = Evenement::query()
                ->whereKey($inscription->evenement_id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var Inscription $lockedInscription */
            $lockedInscription = Inscription::query()
                ->whereKey($inscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInscription->isConfirmed()) {
                throw new BusinessRuleException(
                    message: 'Le paiement de cette inscription a déjà été confirmé.',
                    errorCode: 'ALREADY_CONFIRMED',
                    statusCode: 409,
                );
            }

            if ($lockedInscription->statut === StatutInscription::ANNULEE) {
                throw new BusinessRuleException(
                    message: 'Cette inscription a été annulée et ne peut plus être confirmée.',
                    errorCode: 'REGISTRATION_CANCELLED',
                    statusCode: 422,
                );
            }

            if ($lockedInscription->isPaymentExpired()) {
                throw new BusinessRuleException(
                    message: 'Cette demande de paiement a expiré après 24 heures et ne peut plus être confirmée.',
                    errorCode: 'PAYMENT_EXPIRED',
                    statusCode: 422,
                );
            }

            if ($lockedEvent->isCancelled()) {
                throw new BusinessRuleException(
                    message: 'Cet événement est annulé : la confirmation du paiement n’est plus autorisée.',
                    errorCode: 'EVENT_CANCELLED',
                    statusCode: 422,
                );
            }

            if ($lockedEvent->isDraft() || $lockedEvent->isPast()) {
                throw new BusinessRuleException(
                    message: 'Cet événement est terminé ou non publié : la confirmation du paiement n’est plus autorisée.',
                    errorCode: 'EVENT_PAST',
                    statusCode: 422,
                );
            }

            if ($lockedInscription->tarifCents() <= 0) {
                throw new BusinessRuleException(
                    message: 'Cette inscription ne nécessite aucun paiement.',
                    errorCode: 'FREE_EVENT_NO_PAYMENT',
                    statusCode: 422,
                );
            }

            $lockedInscription->update([
                'statut' => StatutInscription::CONFIRME,
                'date_confirmation_paiement' => now(),
                'confirme_par_utilisateur_id' => $tresorier->id,
                'date_expiration_paiement' => null,
            ]);

            $operation = $this->tresorerieService->createForConfirmedInscription(
                tresorier: $tresorier,
                inscription: $lockedInscription,
                evenement: $lockedEvent,
            );

            $lockedEvent->loadCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']);

            $freshInscription = $lockedInscription->fresh(['utilisateur', 'confirmePar', 'operationFinanciere']);
            $freshInscription->setRelation('evenement', $lockedEvent);

            return [
                'inscription' => $freshInscription,
                'operation' => $operation,
                'evenement' => $lockedEvent,
            ];
        });
    }

    /**
     * Consultation en lecture seule des inscriptions d'un événement pour le Président et le Secrétaire.
     *
     * @return array{
     *     evenement: Evenement,
     *     inscriptions: Collection<int, Inscription>,
     *     counts: array{confirmed: int, pending_payment: int, expired: int, cancelled: int, total: int}
     * }
     */
    public function listForEventManagement(Evenement $evenement): array
    {
        self::expireStalePendingRequests($evenement->id);

        $evenement->loadCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']);

        $inscriptions = Inscription::query()
            ->where('evenement_id', $evenement->id)
            ->with(['utilisateur', 'confirmePar', 'operationFinanciere'])
            ->orderByRaw("CASE WHEN statut IN ('ACTIVE', 'CONFIRME') THEN 0 WHEN statut = 'EN_ATTENTE_PAIEMENT' THEN 1 WHEN statut = 'EXPIREE' THEN 2 ELSE 3 END")
            ->orderByDesc('date_inscription')
            ->orderByDesc('id')
            ->get();

        $counts = [
            'confirmed' => $inscriptions->filter(fn (Inscription $ins): bool => $ins->isConfirmed())->count(),
            'pending_payment' => $inscriptions->where('statut', StatutInscription::EN_ATTENTE_PAIEMENT)->count(),
            'expired' => $inscriptions->where('statut', StatutInscription::EXPIREE)->count(),
            'cancelled' => $inscriptions->where('statut', StatutInscription::ANNULEE)->count(),
            'total' => $inscriptions->count(),
        ];

        return [
            'evenement' => $evenement,
            'inscriptions' => $inscriptions,
            'counts' => $counts,
        ];
    }
}
