<?php

namespace App\Enums;

enum StatutInscription: string
{
    case ACTIVE = 'ACTIVE';
    case CONFIRME = 'CONFIRME';
    case EN_ATTENTE_PAIEMENT = 'EN_ATTENTE_PAIEMENT';
    case EXPIREE = 'EXPIREE';
    case ANNULEE = 'ANNULEE';

    public function isConfirmed(): bool
    {
        return $this === self::ACTIVE || $this === self::CONFIRME;
    }

    public function isPendingPayment(): bool
    {
        return $this === self::EN_ATTENTE_PAIEMENT;
    }

    public function occupiesSeat(): bool
    {
        return $this->isConfirmed() || $this->isPendingPayment();
    }

    /**
     * @return list<string>
     */
    public static function confirmedValues(): array
    {
        return [
            self::ACTIVE->value,
            self::CONFIRME->value,
        ];
    }

    /**
     * @return list<string>
     */
    public static function seatOccupyingValues(): array
    {
        return [
            self::ACTIVE->value,
            self::CONFIRME->value,
            self::EN_ATTENTE_PAIEMENT->value,
        ];
    }
}
