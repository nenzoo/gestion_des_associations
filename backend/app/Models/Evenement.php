<?php

namespace App\Models;

use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Services\TresorerieService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Evenement extends Model
{
    public const CANCELLATION_DEADLINE_HOURS = 24;

    /**
     * @var list<string>
     */
    public const ALLOWED_CATEGORIES = [
        'Soirée',
        'Atelier',
        'Solidarité',
    ];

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
        'categorie',
        'image_path',
        'capacite_max',
        'tarif',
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
            'tarif' => 'decimal:2',
            'statut' => StatutEvenement::class,
        ];
    }

    public function isDraft(): bool
    {
        return $this->statut === StatutEvenement::BROUILLON;
    }

    public function isCancelled(): bool
    {
        return $this->statut === StatutEvenement::ANNULE;
    }

    public function isPast(): bool
    {
        if ($this->statut === StatutEvenement::TERMINE) {
            return true;
        }

        return $this->statut === StatutEvenement::A_VENIR
            && $this->date_evenement !== null
            && $this->date_evenement->lte(now());
    }

    public function isUpcomingOpen(): bool
    {
        return $this->statut === StatutEvenement::A_VENIR
            && $this->date_evenement !== null
            && $this->date_evenement->isFuture();
    }

    public function isCancellationClosed(): bool
    {
        if (! $this->isUpcomingOpen()) {
            return true;
        }

        return $this->date_evenement->lte(now()->addHours(self::CANCELLATION_DEADLINE_HOURS));
    }

    public function effectiveStatus(): StatutEvenement
    {
        if ($this->isDraft()) {
            return StatutEvenement::BROUILLON;
        }

        if ($this->isCancelled()) {
            return StatutEvenement::ANNULE;
        }

        if ($this->isPast()) {
            return StatutEvenement::TERMINE;
        }

        return StatutEvenement::A_VENIR;
    }

    public function tarifCents(): int
    {
        $raw = $this->getRawOriginal('tarif');
        if (is_string($raw) && preg_match('/^\d+(?:\.\d{1,2})?$/', trim($raw))) {
            return TresorerieService::decimalStringToCents($raw);
        }

        $normalized = TresorerieService::normalizeAmountInput($this->tarif ?? '0.00');

        return TresorerieService::decimalStringToCents((string) $normalized);
    }

    public function isPaid(): bool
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
     * @return HasMany<Inscription, $this>
     */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class, 'evenement_id');
    }

    /**
     * Inscriptions confirmées (ACTIVE pour gratuits/historiques, CONFIRME pour payants validés).
     *
     * @return HasMany<Inscription, $this>
     */
    public function activeInscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class, 'evenement_id')
            ->whereIn('statut', StatutInscription::confirmedValues());
    }

    /**
     * Demandes d'inscription payantes en attente de paiement et non encore expirées.
     *
     * @return HasMany<Inscription, $this>
     */
    public function pendingPaymentInscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class, 'evenement_id')
            ->where('statut', StatutInscription::EN_ATTENTE_PAIEMENT->value)
            ->where(function ($query): void {
                $query->whereNull('date_expiration_paiement')
                    ->orWhere('date_expiration_paiement', '>', now());
            });
    }

    /**
     * Ensemble des inscriptions occupant actuellement une place (confirmées + réservations 24h valides).
     *
     * @return HasMany<Inscription, $this>
     */
    public function seatOccupyingInscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class, 'evenement_id')
            ->where(function ($query): void {
                $query->whereIn('statut', StatutInscription::confirmedValues())
                    ->orWhere(function ($pending): void {
                        $pending->where('statut', StatutInscription::EN_ATTENTE_PAIEMENT->value)
                            ->where(function ($valid): void {
                                $valid->whereNull('date_expiration_paiement')
                                    ->orWhere('date_expiration_paiement', '>', now());
                            });
                    });
            });
    }
}
