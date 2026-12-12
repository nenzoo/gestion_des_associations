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
        $totalInscriptionsCount = (int) ($this->inscriptions_count ?? $this->inscriptions()->count());
        $remainingSeats = max(0, $this->capacite_max - $activeCount);
        $effectiveStatus = $this->effectiveStatus();
        $isUpcomingOpen = $this->isUpcomingOpen();
        $isFull = $remainingSeats <= 0;
        $isRegistered = (bool) ($this->viewer_is_registered ?? false);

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
            'statut' => $this->statut->value,
            'statut_effectif' => $effectiveStatus->value,
            'inscrits_count' => $activeCount,
            'total_inscriptions_count' => $totalInscriptionsCount,
            'places_restantes' => $remainingSeats,
            'est_complet' => $isFull,
            'est_inscrit' => $isRegistered,
            'annulation_fermee' => $this->isCancellationClosed(),
            'peut_sinscrire' => $isUpcomingOpen && ! $isFull && ! $isRegistered,
            'peut_supprimer_physiquement' => $totalInscriptionsCount === 0,
            'utilisateur_id' => $this->utilisateur_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
