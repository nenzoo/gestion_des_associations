<?php

namespace App\Services;

use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Exceptions\BusinessRuleException;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class InscriptionService
{
    /**
     * Retourne uniquement les inscriptions actives de l'étudiant connecté
     * ainsi que les événements ouverts proposés en suggestion.
     *
     * @return array{
     *     inscriptions: Collection<int, Inscription>,
     *     suggestions: Collection<int, Evenement>
     * }
     */
    public function listForStudent(Utilisateur $etudiant): array
    {
        $inscriptions = Inscription::query()
            ->where('utilisateur_id', $etudiant->id)
            ->where('statut', StatutInscription::ACTIVE)
            ->whereHas('evenement', function ($query): void {
                $query->where('statut', '!=', StatutEvenement::BROUILLON);
            })
            ->with([
                'evenement' => function ($query): void {
                    $query->withCount(['activeInscriptions', 'inscriptions']);
                },
            ])
            ->get()
            ->sortBy(fn (Inscription $ins) => $ins->evenement?->date_evenement?->timestamp ?? 0)
            ->values();

        $registeredEventIds = [];
        foreach ($inscriptions as $inscription) {
            if ($inscription->evenement !== null) {
                $inscription->evenement->setAttribute('viewer_is_registered', true);
                $registeredEventIds[] = $inscription->evenement_id;
            }
        }

        $suggestions = Evenement::query()
            ->withCount(['activeInscriptions', 'inscriptions'])
            ->where('statut', StatutEvenement::A_VENIR)
            ->where('date_evenement', '>', now())
            ->when(
                count($registeredEventIds) > 0,
                fn ($query) => $query->whereNotIn('id', $registeredEventIds)
            )
            ->orderBy('date_evenement', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->filter(fn (Evenement $evt): bool => ((int) $evt->active_inscriptions_count) < $evt->capacite_max)
            ->values();

        foreach ($suggestions as $evt) {
            $evt->setAttribute('viewer_is_registered', false);
        }

        return [
            'inscriptions' => $inscriptions,
            'suggestions' => $suggestions,
        ];
    }

    /**
     * Inscrit l'étudiant connecté ou réactive atomiquement sa ligne ANNULEE existante.
     *
     * @return array{inscription: Inscription, evenement: Evenement, reactivated: bool}
     */
    public function register(Utilisateur $etudiant, Evenement $evenement): array
    {
        return DB::transaction(function () use ($etudiant, $evenement): array {
            /** @var Evenement $lockedEvent */
            $lockedEvent = Evenement::query()
                ->whereKey($evenement->id)
                ->lockForUpdate()
                ->firstOrFail();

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

            if ($existing !== null && $existing->statut === StatutInscription::ACTIVE) {
                throw new BusinessRuleException(
                    message: 'Tu es déjà inscrit(e) à cet événement.',
                    errorCode: 'ALREADY_REGISTERED',
                    statusCode: 409,
                );
            }

            $activeCount = Inscription::query()
                ->where('evenement_id', $lockedEvent->id)
                ->where('statut', StatutInscription::ACTIVE)
                ->count();

            if ($activeCount >= $lockedEvent->capacite_max) {
                throw new BusinessRuleException(
                    message: 'Cet événement est complet.',
                    errorCode: 'EVENT_FULL',
                    statusCode: 409,
                );
            }

            $reactivated = false;
            if ($existing !== null) {
                // Réactivation sur la même ligne (respect strict de UNIQUE(utilisateur_id, evenement_id))
                $existing->update([
                    'statut' => StatutInscription::ACTIVE,
                    'date_inscription' => now(),
                ]);
                $inscription = $existing->fresh();
                $reactivated = true;
            } else {
                $inscription = Inscription::create([
                    'date_inscription' => now(),
                    'statut' => StatutInscription::ACTIVE,
                    'utilisateur_id' => $etudiant->id,
                    'evenement_id' => $lockedEvent->id,
                ]);
            }

            $lockedEvent->loadCount(['activeInscriptions', 'inscriptions']);
            $lockedEvent->setAttribute('viewer_is_registered', true);
            $inscription->setRelation('evenement', $lockedEvent);

            return [
                'inscription' => $inscription,
                'evenement' => $lockedEvent,
                'reactivated' => $reactivated,
            ];
        });
    }

    /**
     * Annule l'inscription active de l'étudiant connecté (statut = ANNULEE, règle des 24 heures).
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

            if ($existing === null || $existing->statut !== StatutInscription::ACTIVE) {
                throw new BusinessRuleException(
                    message: 'Aucune inscription active trouvée pour cet événement.',
                    errorCode: 'REGISTRATION_NOT_FOUND',
                    statusCode: 404,
                );
            }

            if ($lockedEvent->isCancellationClosed()) {
                throw new BusinessRuleException(
                    message: 'Les annulations sont fermées à moins de 24 h du début de l’événement.',
                    errorCode: 'CANCELLATION_DEADLINE_PASSED',
                    statusCode: 422,
                );
            }

            $existing->update([
                'statut' => StatutInscription::ANNULEE,
            ]);

            $lockedEvent->loadCount(['activeInscriptions', 'inscriptions']);
            $lockedEvent->setAttribute('viewer_is_registered', false);

            $freshInscription = $existing->fresh();
            $freshInscription->setRelation('evenement', $lockedEvent);

            return [
                'inscription' => $freshInscription,
                'evenement' => $lockedEvent,
            ];
        });
    }
}
