<?php

namespace App\Http\Resources;

use App\Models\DemandeAdhesion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DemandeAdhesion
 */
class DemandeAdhesionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'prenom' => $this->prenom,
            'email' => $this->email,
            'numero_etudiant' => $this->numero_etudiant,
            'date_demande' => $this->date_demande?->toIso8601String(),
            'statut' => $this->statut->value,
            'motif_refus' => $this->motif_refus,
            'utilisateur_id' => $this->whenLoaded('utilisateur', fn () => $this->utilisateur?->id),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
