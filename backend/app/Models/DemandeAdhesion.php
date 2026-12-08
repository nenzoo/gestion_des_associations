<?php

namespace App\Models;

use App\Enums\StatutDemande;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DemandeAdhesion extends Model
{
    /**
     * @var string
     */
    protected $table = 'demandes_adhesion';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nom',
        'prenom',
        'email',
        'numero_etudiant',
        'date_demande',
        'statut',
        'motif_refus',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_demande' => 'datetime',
            'statut' => StatutDemande::class,
        ];
    }

    /**
     * @return HasOne<Utilisateur, $this>
     */
    public function utilisateur(): HasOne
    {
        return $this->hasOne(Utilisateur::class, 'demande_adhesion_id');
    }
}
