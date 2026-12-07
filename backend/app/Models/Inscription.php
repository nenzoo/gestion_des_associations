<?php

namespace App\Models;

use App\Enums\StatutInscription;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inscription extends Model
{
    /**
     * @var string
     */
    protected $table = 'inscriptions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'date_inscription',
        'statut',
        'utilisateur_id',
        'evenement_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_inscription' => 'datetime',
            'statut' => StatutInscription::class,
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
     * @return BelongsTo<Evenement, $this>
     */
    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class, 'evenement_id');
    }
}
