<?php

namespace App\Http\Resources;

use App\Models\Annonce;
use App\Services\CoverImageStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Annonce
 */
class AnnonceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $auteur = $this->whenLoaded('utilisateur', function () {
            if ($this->utilisateur === null) {
                return null;
            }

            return [
                'id' => $this->utilisateur->id,
                'nom' => $this->utilisateur->nom,
                'prenom' => $this->utilisateur->prenom,
                'nom_complet' => trim($this->utilisateur->prenom.' '.$this->utilisateur->nom),
                'role' => $this->utilisateur->role->value,
            ];
        });

        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'categorie' => $this->categorie,
            'image_path' => $this->image_path,
            'image_url' => $this->image_path !== null
                ? app(CoverImageStorageService::class)->publicUrl($this->image_path)
                : null,
            'contenu' => $this->contenu,
            'date_publication' => $this->date_publication?->toIso8601String(),
            'utilisateur_id' => $this->utilisateur_id,
            'auteur' => $auteur,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
