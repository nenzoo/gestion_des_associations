<?php

namespace App\Http\Resources;

use App\Models\OperationFinanciereAudit;
use App\Services\TresorerieService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OperationFinanciereAudit
 */
class OperationFinanciereAuditResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tz = TresorerieService::accountingTimezone();
        $createdAtCasablanca = $this->created_at?->copy()->timezone($tz);

        $acteur = $this->whenLoaded('utilisateur', function () {
            if ($this->utilisateur === null) {
                return null;
            }

            // Aucune donnée personnelle sensible exposée (pas d'email personnel, téléphone, etc.)
            return [
                'id' => $this->utilisateur->id,
                'nom_complet' => trim($this->utilisateur->prenom.' '.$this->utilisateur->nom),
                'role' => $this->utilisateur->role->value,
            ];
        });

        return [
            'id' => $this->id,
            'operation_financiere_id' => $this->operation_financiere_id,
            'action' => $this->action->value,
            'action_label' => $this->action->label(),
            'anciennes_valeurs' => $this->anciennes_valeurs,
            'nouvelles_valeurs' => $this->nouvelles_valeurs,
            'utilisateur_id' => $this->utilisateur_id,
            'auteur' => $acteur,
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_local' => $createdAtCasablanca?->format('Y-m-d H:i:s'),
            'fuseau_horaire' => $tz,
        ];
    }
}
