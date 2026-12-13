<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnnonceImage extends Model
{
    /**
     * @var string
     */
    protected $table = 'annonce_images';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'annonce_id',
        'image_path',
        'legende',
        'ordre',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Annonce, $this>
     */
    public function annonce(): BelongsTo
    {
        return $this->belongsTo(Annonce::class, 'annonce_id');
    }
}
