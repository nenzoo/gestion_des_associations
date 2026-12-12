<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Annonce extends Model
{
    /**
     * @var list<string>
     */
    public const ALLOWED_CATEGORIES = [
        'Vie associative',
        'Permanence',
        'Solidarité',
        'Événements',
        'Campus',
    ];

    /**
     * @var string
     */
    protected $table = 'annonces';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'titre',
        'categorie',
        'image_path',
        'contenu',
        'date_publication',
        'utilisateur_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_publication' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Utilisateur, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }
}
