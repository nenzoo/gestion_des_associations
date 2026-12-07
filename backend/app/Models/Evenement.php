<?php

namespace App\Models;

use App\Enums\StatutEvenement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Evenement extends Model
{
    /**
     * @var string
     */
    protected $table = 'evenements';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'titre',
        'description',
        'date_evenement',
        'lieu',
        'capacite_max',
        'statut',
        'utilisateur_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_evenement' => 'datetime',
            'capacite_max' => 'integer',
            'statut' => StatutEvenement::class,
        ];
    }

    /**
     * @return BelongsTo<Utilisateur, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }

    /**
     * @return HasMany<Inscription, $this>
     */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class, 'evenement_id');
    }
}
