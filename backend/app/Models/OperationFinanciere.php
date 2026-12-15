<?php

namespace App\Models;

use App\Enums\TypeOperation;
use App\Services\TresorerieService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        'est_regularisation',
        'operation_origine_id',
        'inscription_id',
        'motif_regularisation',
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
            'est_regularisation' => 'boolean',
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
     * @return BelongsTo<OperationFinanciere, $this>
     */
    public function operationOrigine(): BelongsTo
    {
        return $this->belongsTo(self::class, 'operation_origine_id');
    }

    /**
     * @return BelongsTo<Inscription, $this>
     */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class, 'inscription_id');
    }

    /**
     * @return HasMany<OperationFinanciere, $this>
     */
    public function regularisations(): HasMany
    {
        return $this->hasMany(self::class, 'operation_origine_id');
    }

    /**
     * @return HasMany<OperationFinanciereAudit, $this>
     */
    public function audits(): HasMany
    {
        return $this->hasMany(OperationFinanciereAudit::class, 'operation_financiere_id');
    }

    /**
     * Cliché comptable strictement limité aux données métier nécessaires à l'audit
     * (aucune donnée personnelle sensible).
     *
     * @return array<string, mixed>
     */
    public function toAuditSnapshot(): array
    {
        $cents = TresorerieService::extractOperationCents($this);

        return [
            'type_operation' => $this->type_operation instanceof TypeOperation
                ? $this->type_operation->value
                : (string) $this->type_operation,
            'description' => $this->description,
            'categorie' => $this->categorie,
            'montant' => TresorerieService::centsToDecimalString($cents),
            'date_operation' => $this->date_operation?->format('Y-m-d'),
            'note' => $this->note,
            'justificatif' => $this->justificatif,
            'est_regularisation' => (bool) $this->est_regularisation,
            'operation_origine_id' => $this->operation_origine_id,
            'inscription_id' => $this->inscription_id,
            'motif_regularisation' => $this->motif_regularisation,
        ];
    }
}
