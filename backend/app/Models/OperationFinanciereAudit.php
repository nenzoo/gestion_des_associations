<?php

namespace App\Models;

use App\Enums\ActionAuditTresorerie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationFinanciereAudit extends Model
{
    /**
     * Journal d'audit append-only : seul created_at existe.
     */
    public const UPDATED_AT = null;

    /**
     * @var string
     */
    protected $table = 'operations_financieres_audits';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'operation_financiere_id',
        'utilisateur_id',
        'action',
        'anciennes_valeurs',
        'nouvelles_valeurs',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ActionAuditTresorerie::class,
            'anciennes_valeurs' => 'array',
            'nouvelles_valeurs' => 'array',
            'created_at' => 'datetime',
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
