<?php

namespace App\Services;

use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Exceptions\BusinessRuleException;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\Utilisateur;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class EvenementService
{
    public function __construct(
        private readonly CoverImageStorageService $coverImageStorage,
    ) {}
    /**
     * Catalogue public / étudiant : n'expose jamais les BROUILLON.
     *
     * @return Collection<int, Evenement>
     */
    public function listPublic(
        ?string $categorie = null,
        ?string $search = null,
        ?string $statut = null,
        ?Utilisateur $viewer = null,
    ): Collection {
        InscriptionService::expireStalePendingRequests();

        $query = Evenement::query()
            ->withCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions'])
            ->where('statut', '!=', StatutEvenement::BROUILLON);

        if ($statut === null || $statut === '' || $statut === StatutEvenement::A_VENIR->value) {
            $query->where('statut', StatutEvenement::A_VENIR)
                ->where('date_evenement', '>', now());
        } elseif ($statut === StatutEvenement::TERMINE->value) {
            $query->where(function ($subQuery): void {
                $subQuery->where('statut', StatutEvenement::TERMINE)
                    ->orWhere(function ($pastUpcoming): void {
                        $pastUpcoming->where('statut', StatutEvenement::A_VENIR)
                            ->where('date_evenement', '<=', now());
                    });
            });
        } elseif ($statut === StatutEvenement::ANNULE->value) {
            $query->where('statut', StatutEvenement::ANNULE);
        } elseif ($statut !== 'ALL') {
            throw new BusinessRuleException(
                message: 'Le statut demandé est invalide.',
                errorCode: 'INVALID_STATUS_FILTER',
                statusCode: 422,
                field: 'statut',
            );
        }

        $this->applyCategoryAndSearchFilters($query, $categorie, $search);

        $evenements = $query
            ->orderBy('date_evenement', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        return $this->hydrateViewerRegistrationState($evenements, $viewer);
    }

    /**
     * Vue de gestion (Présidence / Secrétariat) : tous les onglets + compteurs exacts.
     *
     * @return array{
     *     evenements: Collection<int, Evenement>,
     *     brouillons: Collection<int, Evenement>,
     *     counts: array{upcoming: int, drafts: int, past: int, cancelled: int}
     * }
     */
    public function listForManagement(
        string $tab = 'UPCOMING',
        ?string $categorie = null,
        ?string $search = null,
    ): array {
        InscriptionService::expireStalePendingRequests();

        $now = now();
        $normalizedTab = strtoupper(trim($tab));

        $query = Evenement::query()->withCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']);

        match ($normalizedTab) {
            'UPCOMING' => $query->where('statut', StatutEvenement::A_VENIR)
                ->where('date_evenement', '>', $now),
            'DRAFTS' => $query->where('statut', StatutEvenement::BROUILLON),
            'PAST' => $query->where(function ($subQuery) use ($now): void {
                $subQuery->where('statut', StatutEvenement::TERMINE)
                    ->orWhere(function ($pastUpcoming) use ($now): void {
                        $pastUpcoming->where('statut', StatutEvenement::A_VENIR)
                            ->where('date_evenement', '<=', $now);
                    });
            }),
            'CANCELLED' => $query->where('statut', StatutEvenement::ANNULE),
            'ALL' => null,
            default => throw new BusinessRuleException(
                message: 'L’onglet de filtre demandé est invalide.',
                errorCode: 'INVALID_TAB_FILTER',
                statusCode: 422,
                field: 'tab',
            ),
        };

        $this->applyCategoryAndSearchFilters($query, $categorie, $search);

        $direction = in_array($normalizedTab, ['PAST', 'CANCELLED'], true) ? 'desc' : 'asc';
        $evenements = $query
            ->orderBy('date_evenement', $direction)
            ->orderBy('id', $direction)
            ->get();

        $brouillons = Evenement::query()
            ->withCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions'])
            ->where('statut', StatutEvenement::BROUILLON)
            ->orderByDesc('updated_at')
            ->get();

        $counts = [
            'upcoming' => Evenement::query()
                ->where('statut', StatutEvenement::A_VENIR)
                ->where('date_evenement', '>', $now)
                ->count(),
            'drafts' => Evenement::query()
                ->where('statut', StatutEvenement::BROUILLON)
                ->count(),
            'past' => Evenement::query()
                ->where(function ($subQuery) use ($now): void {
                    $subQuery->where('statut', StatutEvenement::TERMINE)
                        ->orWhere(function ($pastUpcoming) use ($now): void {
                            $pastUpcoming->where('statut', StatutEvenement::A_VENIR)
                                ->where('date_evenement', '<=', $now);
                        });
                })
                ->count(),
            'cancelled' => Evenement::query()
                ->where('statut', StatutEvenement::ANNULE)
                ->count(),
        ];

        return [
            'evenements' => $evenements,
            'brouillons' => $brouillons,
            'counts' => $counts,
        ];
    }

    public function loadForViewer(Evenement $evenement, ?Utilisateur $viewer = null): Evenement
    {
        InscriptionService::expireStalePendingRequests($evenement->id);
        $evenement->loadCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']);

        if ($viewer !== null) {
            /** @var Inscription|null $viewerInscription */
            $viewerInscription = Inscription::query()
                ->where('utilisateur_id', $viewer->id)
                ->where('evenement_id', $evenement->id)
                ->first();

            $evenement->setAttribute('viewer_is_registered', $viewerInscription?->isConfirmed() ?? false);
            $evenement->setAttribute('viewer_is_pending_payment', $viewerInscription?->isPendingPayment() ?? false);
            $evenement->setAttribute('viewer_registration_status', $viewerInscription?->statut->value);
        }

        return $evenement;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Utilisateur $author, array $data, ?UploadedFile $image = null): Evenement
    {
        $isDraft = ($data['statut'] ?? null) === StatutEvenement::BROUILLON->value
            || (bool) ($data['en_brouillon'] ?? false);

        $statut = $isDraft ? StatutEvenement::BROUILLON : StatutEvenement::A_VENIR;

        $dateEvenement = ! empty($data['date_evenement'])
            ? Carbon::parse($data['date_evenement'])
            : now()->addDays(7);

        if (! $isDraft && $dateEvenement->lte(now())) {
            throw new BusinessRuleException(
                message: 'La date d’un événement publié doit être strictement postérieure à la date actuelle.',
                errorCode: 'PAST_EVENT_DATE',
                statusCode: 422,
                field: 'date_evenement',
            );
        }

        $storedImagePath = $image !== null
            ? $this->coverImageStorage->store($image, CoverImageStorageService::DIRECTORY_EVENEMENTS)
            : null;

        try {
            $evenement = Evenement::create([
                'titre' => trim((string) $data['titre']),
                'description' => trim((string) ($data['description'] ?? '')),
                'date_evenement' => $dateEvenement,
                'lieu' => trim((string) ($data['lieu'] ?? '')),
                'categorie' => isset($data['categorie']) && trim((string) $data['categorie']) !== ''
                    ? trim((string) $data['categorie'])
                    : null,
                'image_path' => $storedImagePath,
                'capacite_max' => isset($data['capacite_max']) && $data['capacite_max'] !== null
                    ? (int) $data['capacite_max']
                    : 1,
                'tarif' => isset($data['tarif']) && $data['tarif'] !== null
                    ? $this->normalizeDecimalTarif($data['tarif'])
                    : '0.00',
                'statut' => $statut,
                'utilisateur_id' => $author->id,
            ]);
        } catch (\Throwable $e) {
            if ($storedImagePath !== null) {
                $this->coverImageStorage->delete($storedImagePath);
            }
            throw $e;
        }

        return $evenement->loadCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Evenement $evenement,
        array $data,
        bool $publish = false,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): Evenement {
        $newImagePath = $image !== null
            ? $this->coverImageStorage->store($image, CoverImageStorageService::DIRECTORY_EVENEMENTS)
            : null;

        $previousImagePath = null;
        $nextImagePath = null;

        try {
            $updated = DB::transaction(function () use (
                $evenement,
                $data,
                $publish,
                $newImagePath,
                $removeImage,
                &$previousImagePath,
                &$nextImagePath,
            ): Evenement {
                /** @var Evenement $locked */
                $locked = Evenement::query()
                    ->whereKey($evenement->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->isCancelled()) {
                    throw new BusinessRuleException(
                        message: 'Un événement annulé ne peut plus être modifié.',
                        errorCode: 'CANCELLED_EVENT_IMMUTABLE',
                        statusCode: 422,
                    );
                }

                if ($locked->isPast() && ! $locked->isDraft()) {
                    throw new BusinessRuleException(
                        message: 'Un événement déjà passé ou terminé ne peut plus être modifié.',
                        errorCode: 'PAST_EVENT_IMMUTABLE',
                        statusCode: 422,
                    );
                }

                $nextTitre = array_key_exists('titre', $data)
                    ? trim((string) $data['titre'])
                    : $locked->titre;
                $nextDescription = array_key_exists('description', $data)
                    ? trim((string) ($data['description'] ?? ''))
                    : $locked->description;
                $nextLieu = array_key_exists('lieu', $data)
                    ? trim((string) ($data['lieu'] ?? ''))
                    : $locked->lieu;
                $nextCategorie = array_key_exists('categorie', $data)
                    ? ($data['categorie'] !== null && trim((string) $data['categorie']) !== ''
                        ? trim((string) $data['categorie'])
                        : null)
                    : $locked->categorie;
                $nextDate = array_key_exists('date_evenement', $data) && $data['date_evenement'] !== null
                    ? Carbon::parse($data['date_evenement'])
                    : $locked->date_evenement;
                $nextCapacite = array_key_exists('capacite_max', $data) && $data['capacite_max'] !== null
                    ? (int) $data['capacite_max']
                    : $locked->capacite_max;
                $nextTarif = array_key_exists('tarif', $data) && $data['tarif'] !== null
                    ? $this->normalizeDecimalTarif($data['tarif'])
                    : number_format((float) $locked->tarif, 2, '.', '');

                $willBePublished = ($locked->isDraft() && $publish)
                    || $locked->statut === StatutEvenement::A_VENIR;

                if ($willBePublished) {
                    $this->assertCompleteForPublication(
                        titre: $nextTitre,
                        description: $nextDescription,
                        lieu: $nextLieu,
                        categorie: $nextCategorie,
                        dateEvenement: $nextDate,
                        capaciteMax: $nextCapacite,
                        requireFutureDate: ($locked->isDraft() && $publish) || array_key_exists('date_evenement', $data),
                    );
                }

                InscriptionService::expireStalePendingRequests($locked->id);
                $occupiedRegistrations = $locked->seatOccupyingInscriptions()->count();
                if ($nextCapacite < $occupiedRegistrations) {
                    throw new BusinessRuleException(
                        message: "La capacité ne peut pas être inférieure au nombre de places déjà occupées ({$occupiedRegistrations}).",
                        errorCode: 'CAPACITY_BELOW_REGISTRATIONS',
                        statusCode: 422,
                        field: 'capacite_max',
                    );
                }

                $previousImagePath = $locked->image_path;
                if ($newImagePath !== null) {
                    $nextImagePath = $newImagePath;
                } elseif ($removeImage) {
                    $nextImagePath = null;
                } else {
                    $nextImagePath = $previousImagePath;
                }

                $locked->update([
                    'titre' => $nextTitre,
                    'description' => $nextDescription,
                    'date_evenement' => $nextDate,
                    'lieu' => $nextLieu,
                    'categorie' => $nextCategorie,
                    'image_path' => $nextImagePath,
                    'capacite_max' => $nextCapacite,
                    'tarif' => $nextTarif,
                    'statut' => ($locked->isDraft() && $publish) ? StatutEvenement::A_VENIR : $locked->statut,
                ]);

                return $locked->fresh()->loadCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']);
            });
        } catch (\Throwable $e) {
            if ($newImagePath !== null) {
                $this->coverImageStorage->delete($newImagePath);
            }
            throw $e;
        }

        if ($previousImagePath !== null && $previousImagePath !== $nextImagePath) {
            $this->coverImageStorage->delete($previousImagePath);
        }

        return $updated;
    }

    /**
     * @return array{evenement: Evenement, cancelled_inscriptions_count: int}
     */
    public function cancel(Evenement $evenement): array
    {
        return DB::transaction(function () use ($evenement): array {
            /** @var Evenement $locked */
            $locked = Evenement::query()
                ->whereKey($evenement->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isCancelled()) {
                throw new BusinessRuleException(
                    message: 'Cet événement est déjà annulé.',
                    errorCode: 'ALREADY_CANCELLED',
                    statusCode: 409,
                );
            }

            if ($locked->isDraft()) {
                throw new BusinessRuleException(
                    message: 'Un brouillon ne peut pas être annulé : supprimez-le directement.',
                    errorCode: 'DRAFT_CANNOT_BE_CANCELLED',
                    statusCode: 422,
                );
            }

            if ($locked->isPast()) {
                throw new BusinessRuleException(
                    message: 'Un événement déjà passé ou terminé ne peut plus être annulé.',
                    errorCode: 'PAST_EVENT_CANNOT_BE_CANCELLED',
                    statusCode: 422,
                );
            }

            $locked->update([
                'statut' => StatutEvenement::ANNULE,
            ]);

            $cancelledCount = Inscription::query()
                ->where('evenement_id', $locked->id)
                ->whereIn('statut', StatutInscription::seatOccupyingValues())
                ->update([
                    'statut' => StatutInscription::ANNULEE->value,
                    'date_expiration_paiement' => null,
                    'updated_at' => now(),
                ]);

            return [
                'evenement' => $locked->fresh()->loadCount(['activeInscriptions', 'pendingPaymentInscriptions', 'inscriptions']),
                'cancelled_inscriptions_count' => $cancelledCount,
            ];
        });
    }

    public function delete(Evenement $evenement): void
    {
        $imagePathToDelete = null;

        DB::transaction(function () use ($evenement, &$imagePathToDelete): void {
            /** @var Evenement $locked */
            $locked = Evenement::query()
                ->whereKey($evenement->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->inscriptions()->exists()) {
                throw new BusinessRuleException(
                    message: 'Cet événement possède un historique d’inscriptions et ne peut pas être supprimé physiquement. Utilisez l’annulation.',
                    errorCode: 'EVENT_HAS_INSCRIPTIONS',
                    statusCode: 409,
                );
            }

            $imagePathToDelete = $locked->image_path;
            $locked->delete();
        });

        if ($imagePathToDelete !== null) {
            $this->coverImageStorage->delete($imagePathToDelete);
        }
    }

    private function assertCompleteForPublication(
        string $titre,
        string $description,
        string $lieu,
        ?string $categorie,
        ?Carbon $dateEvenement,
        int $capaciteMax,
        bool $requireFutureDate,
    ): void {
        if ($titre === '') {
            throw new BusinessRuleException(
                message: 'Le titre est obligatoire pour publier l’événement.',
                errorCode: 'INCOMPLETE_EVENT',
                statusCode: 422,
                field: 'titre',
            );
        }

        if ($description === '') {
            throw new BusinessRuleException(
                message: 'La description est obligatoire pour publier l’événement.',
                errorCode: 'INCOMPLETE_EVENT',
                statusCode: 422,
                field: 'description',
            );
        }

        if ($lieu === '') {
            throw new BusinessRuleException(
                message: 'Le lieu est obligatoire pour publier l’événement.',
                errorCode: 'INCOMPLETE_EVENT',
                statusCode: 422,
                field: 'lieu',
            );
        }

        if ($categorie === null || ! in_array($categorie, Evenement::ALLOWED_CATEGORIES, true)) {
            throw new BusinessRuleException(
                message: 'Une catégorie valide est obligatoire pour publier l’événement.',
                errorCode: 'INCOMPLETE_EVENT',
                statusCode: 422,
                field: 'categorie',
            );
        }

        if ($capaciteMax < 1) {
            throw new BusinessRuleException(
                message: 'La capacité maximale doit être supérieure ou égale à 1.',
                errorCode: 'INVALID_CAPACITY',
                statusCode: 422,
                field: 'capacite_max',
            );
        }

        if ($dateEvenement === null || ($requireFutureDate && $dateEvenement->lte(now()))) {
            throw new BusinessRuleException(
                message: 'Impossible de publier ou programmer un événement sur une date déjà passée.',
                errorCode: 'PAST_EVENT_DATE',
                statusCode: 422,
                field: 'date_evenement',
            );
        }
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<Evenement>  $query
     */
    private function applyCategoryAndSearchFilters($query, ?string $categorie, ?string $search): void
    {
        $cleanCat = trim((string) $categorie);
        if ($cleanCat !== '' && strtolower($cleanCat) !== 'all') {
            $query->where('categorie', $cleanCat);
        }

        $cleanSearch = trim((string) $search);
        if ($cleanSearch !== '') {
            $like = '%'.mb_strtolower($cleanSearch).'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery->whereRaw('LOWER(titre) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(lieu) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(categorie, \'\')) LIKE ?', [$like]);
            });
        }
    }

    /**
     * @param  Collection<int, Evenement>  $evenements
     * @return Collection<int, Evenement>
     */
    private function hydrateViewerRegistrationState(Collection $evenements, ?Utilisateur $viewer): Collection
    {
        if ($viewer === null || $evenements->isEmpty()) {
            return $evenements;
        }

        $viewerInscriptions = Inscription::query()
            ->where('utilisateur_id', $viewer->id)
            ->whereIn('evenement_id', $evenements->pluck('id'))
            ->get()
            ->keyBy('evenement_id');

        foreach ($evenements as $evenement) {
            /** @var Inscription|null $ins */
            $ins = $viewerInscriptions->get($evenement->id);
            $evenement->setAttribute('viewer_is_registered', $ins?->isConfirmed() ?? false);
            $evenement->setAttribute('viewer_is_pending_payment', $ins?->isPendingPayment() ?? false);
            $evenement->setAttribute('viewer_registration_status', $ins?->statut->value);
        }

        return $evenements;
    }

    private function normalizeDecimalTarif(mixed $rawTarif): string
    {
        $clean = trim((string) $rawTarif);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $clean)) {
            throw new BusinessRuleException(
                message: 'Le tarif doit être un montant décimal positif avec au plus 2 décimales.',
                errorCode: 'INVALID_TARIF',
                statusCode: 422,
                field: 'tarif',
            );
        }

        $parts = explode('.', $clean);
        $integerPart = ltrim($parts[0], '0');
        if ($integerPart === '') {
            $integerPart = '0';
        }
        $decimalPart = str_pad($parts[1] ?? '', 2, '0', STR_PAD_RIGHT);

        return "{$integerPart}.{$decimalPart}";
    }
}
