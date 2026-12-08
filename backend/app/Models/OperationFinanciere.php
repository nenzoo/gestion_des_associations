<?php

namespace App\Models;

use App\Enums\TypeOperation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationFinanciere extends Model
{
    /**
     * @var list<string>
     */
    public const ALLOWED_CATEGORIES = [
        'Solidarité',
        'Subventions',
        'Événements',
        'Billetterie',
        'Adhésions',
        'Communication',
        'Fonctionnement',
    ];

    /**
     * @var string
     */
    protected $table = 'operations_financieres';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'description',
        'categorie',
        'montant',
        'date_operation',
        'type_operation',
        'note',
        'justificatif',
        'utilisateur_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'montant' => 'decimal:2',
            'date_operation' => 'date',
            'type_operation' => TypeOperation::class,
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
