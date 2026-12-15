<?php

namespace App\Http\Resources;

use App\Enums\TypeOperation;
use App\Models\OperationFinanciere;
use App\Services\TresorerieService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OperationFinanciere
 */
class OperationFinanciereResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $cents = TresorerieService::extractOperationCents($this->resource);
        $montantString = TresorerieService::centsToDecimalString($cents);
        $recordingDate = TresorerieService::recordingDateOf($this->resource);
        $isLocked = TresorerieService::isOperationLocked($this->resource) || $this->inscription_id !== null;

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

        $origine = $this->whenLoaded('operationOrigine', function () {
            if ($this->operationOrigine === null) {
                return null;
            }

            $originCents = TresorerieService::extractOperationCents($this->operationOrigine);

            return [
                'id' => $this->operationOrigine->id,
                'type_operation' => $this->operationOrigine->type_operation->value,
                'description' => $this->operationOrigine->description,
                'montant' => TresorerieService::centsToDecimalString($originCents),
                'date_operation' => $this->operationOrigine->date_operation?->format('Y-m-d'),
            ];
        });

        return [
            'id' => $this->id,
            'type_operation' => $this->type_operation->value,
            'type_label' => $this->type_operation === TypeOperation::RECETTE ? 'Recette' : 'Dépense',
            'description' => $this->description,
            'categorie' => $this->categorie,
            'montant' => $montantString,
            'montant_centimes' => $cents,
            'date_operation' => $this->date_operation?->format('Y-m-d'),
            'date_enregistrement' => $recordingDate,
            'est_verrouillee' => $isLocked,
            'est_modifiable' => ! $isLocked,
            'est_regularisation' => (bool) $this->est_regularisation,
            'operation_origine_id' => $this->operation_origine_id,
            'inscription_id' => $this->inscription_id,
            'est_issue_inscription' => $this->inscription_id !== null,
            'motif_regularisation' => $this->motif_regularisation ?? '',
            'operation_origine' => $origine,
            'regularisations_count' => (int) ($this->regularisations_count ?? 0),
            'note' => $this->note ?? '',
            'justificatif' => $this->justificatif ?? '',
            'utilisateur_id' => $this->utilisateur_id,
            'auteur' => $auteur,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
