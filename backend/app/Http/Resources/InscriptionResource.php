<?php

namespace App\Http\Resources;

use App\Enums\StatutInscription;
use App\Models\Inscription;
use App\Services\TresorerieService;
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
        $tarifCents = $this->tarifCents();
        $isConfirmed = $this->isConfirmed();
        $isPending = $this->isPendingPayment();
        $isExpired = $this->statut === StatutInscription::EXPIREE;
        $isCancelled = $this->statut === StatutInscription::ANNULEE;

        $remainingSeconds = null;
        if ($isPending && $this->date_expiration_paiement !== null) {
            $remainingSeconds = max(0, (int) now()->diffInSeconds($this->date_expiration_paiement, false));
        }

        $utilisateur = $this->whenLoaded('utilisateur', function () {
            if ($this->utilisateur === null) {
                return null;
            }

            return [
                'id' => $this->utilisateur->id,
                'nom' => $this->utilisateur->nom,
                'prenom' => $this->utilisateur->prenom,
                'nom_complet' => trim($this->utilisateur->prenom.' '.$this->utilisateur->nom),
                'email' => $this->utilisateur->email,
                'numero_etudiant' => $this->utilisateur->numero_etudiant,
            ];
        });

        $confirmePar = $this->whenLoaded('confirmePar', function () {
            if ($this->confirmePar === null) {
                return null;
            }

            return [
                'id' => $this->confirmePar->id,
                'nom' => $this->confirmePar->nom,
                'prenom' => $this->confirmePar->prenom,
                'nom_complet' => trim($this->confirmePar->prenom.' '.$this->confirmePar->nom),
                'role' => $this->confirmePar->role->value,
            ];
        });

        $operationFinanciere = $this->whenLoaded('operationFinanciere', function () {
            if ($this->operationFinanciere === null) {
                return null;
            }

            $cents = TresorerieService::extractOperationCents($this->operationFinanciere);

            return [
                'id' => $this->operationFinanciere->id,
                'type_operation' => $this->operationFinanciere->type_operation->value,
                'categorie' => $this->operationFinanciere->categorie,
                'montant' => TresorerieService::centsToDecimalString($cents),
                'montant_centimes' => $cents,
                'date_operation' => $this->operationFinanciere->date_operation?->format('Y-m-d'),
                'justificatif' => $this->operationFinanciere->justificatif,
            ];
        });

        return [
            'id' => $this->id,
            'date_inscription' => $this->date_inscription?->toIso8601String(),
            'statut' => $this->statut->value,
            'statut_affichage' => $isConfirmed ? StatutInscription::CONFIRME->value : $this->statut->value,
            'est_confirmee' => $isConfirmed,
            'est_en_attente_paiement' => $isPending,
            'est_expiree' => $isExpired,
            'est_annulee' => $isCancelled,
            'est_payante' => $tarifCents > 0,
            'montant_tarif' => TresorerieService::centsToDecimalString($tarifCents),
            'montant_tarif_centimes' => $tarifCents,
            'date_expiration_paiement' => $this->date_expiration_paiement?->toIso8601String(),
            'secondes_restantes_paiement' => $remainingSeconds,
            'date_confirmation_paiement' => $this->date_confirmation_paiement?->toIso8601String(),
            'confirme_par_utilisateur_id' => $this->confirme_par_utilisateur_id,
            'confirme_par' => $confirmePar,
            'operation_financiere_id' => $this->relationLoaded('operationFinanciere')
                ? $this->operationFinanciere?->id
                : null,
            'operation_financiere' => $operationFinanciere,
            'utilisateur_id' => $this->utilisateur_id,
            'utilisateur' => $utilisateur,
            'evenement_id' => $this->evenement_id,
            'evenement' => $this->whenLoaded('evenement', function () use ($request) {
                return (new EvenementResource($this->evenement))->resolve($request);
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
