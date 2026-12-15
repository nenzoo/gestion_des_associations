<?php

namespace App\Models;

use App\Enums\StatutInscription;
use App\Services\TresorerieService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Inscription extends Model
{
    public const PAYMENT_RESERVATION_HOURS = 24;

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
        'montant_tarif',
        'date_expiration_paiement',
        'date_confirmation_paiement',
        'confirme_par_utilisateur_id',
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
            'montant_tarif' => 'decimal:2',
            'date_expiration_paiement' => 'datetime',
            'date_confirmation_paiement' => 'datetime',
        ];
    }

    public function isConfirmed(): bool
    {
        return $this->statut->isConfirmed();
    }

    public function isPendingPayment(): bool
    {
        return $this->statut->isPendingPayment();
    }

    public function isPaymentExpired(): bool
    {
        if ($this->statut === StatutInscription::EXPIREE) {
            return true;
        }

        return $this->statut === StatutInscription::EN_ATTENTE_PAIEMENT
            && $this->date_expiration_paiement !== null
            && $this->date_expiration_paiement->lte(now());
    }

    public function tarifCents(): int
    {
        $raw = $this->getRawOriginal('montant_tarif');
        if (is_string($raw) && preg_match('/^\d+(?:\.\d{1,2})?$/', trim($raw))) {
            return TresorerieService::decimalStringToCents($raw);
        }

        $normalized = TresorerieService::normalizeAmountInput($this->montant_tarif ?? '0.00');

        return TresorerieService::decimalStringToCents((string) $normalized);
    }

    public function isPaidRegistration(): bool
    {
        return $this->tarifCents() > 0;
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

    /**
     * @return BelongsTo<Utilisateur, $this>
     */
    public function confirmePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'confirme_par_utilisateur_id');
    }

    /**
     * @return HasOne<OperationFinanciere, $this>
     */
    public function operationFinanciere(): HasOne
    {
        return $this->hasOne(OperationFinanciere::class, 'inscription_id');
    }
}
