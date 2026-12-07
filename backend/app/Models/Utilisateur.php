<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Utilisateur extends Authenticatable
{
    use Notifiable;

    /**
     * @var string
     */
    protected $table = 'utilisateurs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nom',
        'prenom',
        'email',
        'mot_de_passe',
        'telephone',
        'numero_etudiant',
        'role',
        'statut_adhesion',
        'motif_revocation',
        'date_revocation',
        'demande_adhesion_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'mot_de_passe',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mot_de_passe' => 'hashed',
            'role' => Role::class,
            'statut_adhesion' => StatutAdhesion::class,
            'date_revocation' => 'datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'mot_de_passe';
    }

    /**
     * @return BelongsTo<DemandeAdhesion, $this>
     */
    public function demandeAdhesion(): BelongsTo
    {
        return $this->belongsTo(DemandeAdhesion::class, 'demande_adhesion_id');
    }

    /**
     * @return HasMany<Inscription, $this>
     */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<Evenement, $this>
     */
    public function evenements(): HasMany
    {
        return $this->hasMany(Evenement::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<Annonce, $this>
     */
    public function annonces(): HasMany
    {
        return $this->hasMany(Annonce::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<OperationFinanciere, $this>
     */
    public function operationsFinancieres(): HasMany
    {
        return $this->hasMany(OperationFinanciere::class, 'utilisateur_id');
    }
}
