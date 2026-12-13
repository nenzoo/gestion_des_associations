<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Services\InstitutionalEmailService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Utilisateur extends Authenticatable
{
    use HasApiTokens, Notifiable;

    /**
     * @var string
     */
    protected $table = 'utilisateurs';

    /**
     * @var string
     */
    protected $authPasswordName = 'mot_de_passe';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nom',
        'prenom',
        'email',
        'email_personnel',
        'mot_de_passe',
        'telephone',
        'numero_etudiant',
        'role',
        'statut_adhesion',
        'compte_actif',
        'date_fin_mandat',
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
            'compte_actif' => 'boolean',
            'date_fin_mandat' => 'datetime',
            'date_revocation' => 'datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'mot_de_passe';
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::ADMINISTRATEUR;
    }

    public function isBoardMember(): bool
    {
        return in_array($this->role, [
            Role::PRESIDENT,
            Role::SECRETAIRE,
            Role::TRESORIER,
        ], true);
    }

    public function isOrdinaryMember(): bool
    {
        return $this->role === Role::ETUDIANT;
    }

    public function hasEndedMandate(): bool
    {
        return $this->date_fin_mandat !== null;
    }

    public function isFormerPresident(): bool
    {
        return $this->role === Role::PRESIDENT && $this->hasEndedMandate();
    }

    public function isAccountActive(): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return (bool) ($this->compte_actif ?? true) && ! $this->hasEndedMandate();
    }

    public function isRevoked(): bool
    {
        return $this->statut_adhesion === StatutAdhesion::REVOQUEE;
    }

    public function isActiveMember(): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->isAccountActive()
            && $this->statut_adhesion === StatutAdhesion::ACTIVE;
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            Role::ADMINISTRATEUR => 'Administrateur',
            Role::ETUDIANT => 'Membre',
            Role::PRESIDENT => 'Présidente',
            Role::SECRETAIRE => 'Secrétaire',
            Role::TRESORIER => 'Trésorier',
        };
    }

    public function personalEmail(): string
    {
        if ($this->email_personnel !== null && trim($this->email_personnel) !== '') {
            return $this->email_personnel;
        }

        return $this->email;
    }

    /**
     * Route les notifications e-mail vers l'adresse personnelle afin de ne jamais
     * dépendre d'une boîte institutionnelle potentiellement non configurée en réception.
     */
    public function routeNotificationForMail(): string
    {
        return $this->personalEmail();
    }

    public function institutionalEmail(): ?string
    {
        return app(InstitutionalEmailService::class)->resolveForUser($this);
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
