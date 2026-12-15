<?php

namespace App\Http\Resources;

use App\Models\Evenement;
use App\Services\CoverImageStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Evenement
 */
class EvenementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $activeCount = (int) ($this->active_inscriptions_count ?? $this->activeInscriptions()->count());
        $pendingPaymentCount = (int) ($this->pending_payment_inscriptions_count ?? $this->pendingPaymentInscriptions()->count());
        $occupiedSeatsCount = $activeCount + $pendingPaymentCount;
        $totalInscriptionsCount = (int) ($this->inscriptions_count ?? $this->inscriptions()->count());
        $remainingSeats = max(0, $this->capacite_max - $occupiedSeatsCount);
        $effectiveStatus = $this->effectiveStatus();
        $isUpcomingOpen = $this->isUpcomingOpen();
        $isFull = $remainingSeats <= 0;
        $isRegistered = (bool) ($this->viewer_is_registered ?? false);
        $isPendingPayment = (bool) ($this->viewer_is_pending_payment ?? false);
        $viewerRegistrationStatus = $this->viewer_registration_status ?? null;
        $tarifCents = $this->tarifCents();

        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'description' => $this->description,
            'date_evenement' => $this->date_evenement?->toIso8601String(),
            'lieu' => $this->lieu,
            'categorie' => $this->categorie,
            'image_path' => $this->image_path,
            'image_url' => $this->image_path !== null
                ? app(CoverImageStorageService::class)->publicUrl($this->image_path)
                : null,
            'capacite_max' => $this->capacite_max,
            'tarif' => (string) ($this->tarif ?? '0.00'),
            'tarif_centimes' => $tarifCents,
            'est_payant' => $tarifCents > 0,
            'statut' => $this->statut->value,
            'statut_effectif' => $effectiveStatus->value,
            'inscrits_count' => $activeCount,
            'en_attente_paiement_count' => $pendingPaymentCount,
            'places_occupees_count' => $occupiedSeatsCount,
            'total_inscriptions_count' => $totalInscriptionsCount,
            'places_restantes' => $remainingSeats,
            'est_complet' => $isFull,
            'est_inscrit' => $isRegistered,
            'est_en_attente_paiement' => $isPendingPayment,
            'statut_inscription_viewer' => $viewerRegistrationStatus,
            'annulation_fermee' => $this->isCancellationClosed(),
            'peut_sinscrire' => $isUpcomingOpen && ! $isFull && ! $isRegistered && ! $isPendingPayment,
            'peut_supprimer_physiquement' => $totalInscriptionsCount === 0,
            'utilisateur_id' => $this->utilisateur_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
