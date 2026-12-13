<?php

namespace App\Http\Resources;

use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Utilisateur
 */
class UtilisateurResource extends JsonResource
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
            'email_personnel' => $this->personalEmail(),
            'email_institutionnel' => $this->institutionalEmail(),
            'telephone' => $this->telephone,
            'numero_etudiant' => $this->numero_etudiant,
            'role' => $this->role->value,
            'role_label' => $this->roleLabel(),
            'statut_adhesion' => $this->statut_adhesion?->value,
            'compte_actif' => $this->isAccountActive(),
            'date_fin_mandat' => $this->date_fin_mandat?->toIso8601String(),
            'est_ancien_president' => $this->isFormerPresident(),
            'motif_revocation' => $this->motif_revocation,
            'date_revocation' => $this->date_revocation?->toIso8601String(),
            'demande_adhesion_id' => $this->demande_adhesion_id,
            'is_board_account' => $this->isBoardMember(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
