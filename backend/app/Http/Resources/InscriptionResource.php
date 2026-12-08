<?php

namespace App\Http\Resources;

use App\Models\Inscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Inscription
 */
class InscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date_inscription' => $this->date_inscription?->toIso8601String(),
            'statut' => $this->statut->value,
            'utilisateur_id' => $this->utilisateur_id,
            'evenement_id' => $this->evenement_id,
            'evenement' => $this->whenLoaded('evenement', function () use ($request) {
                return (new EvenementResource($this->evenement))->resolve($request);
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
