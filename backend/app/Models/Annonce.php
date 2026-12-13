<?php

namespace App\Models;

use App\Enums\TypePublication;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
     * Nombre maximal d'images supplémentaires par article détaillé.
     */
    public const MAX_ADDITIONAL_IMAGES = 8;

    /**
     * @var string
     */
    protected $table = 'annonces';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'titre',
        'type_publication',
        'categorie',
        'resume',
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
            'type_publication' => TypePublication::class,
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

    /**
     * @return HasMany<AnnonceImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(AnnonceImage::class, 'annonce_id')
            ->orderBy('ordre')
            ->orderBy('id');
    }

    public function resolvedType(): TypePublication
    {
        return $this->type_publication instanceof TypePublication
            ? $this->type_publication
            : TypePublication::ANNONCE_COURTE;
    }

    public function isDetailedArticle(): bool
    {
        return $this->resolvedType() === TypePublication::ARTICLE_DETAILLE;
    }
}
