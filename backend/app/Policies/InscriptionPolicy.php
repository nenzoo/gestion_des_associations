<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Inscription;
use App\Models\Utilisateur;

class InscriptionPolicy
{
    public function viewOwn(Utilisateur $utilisateur): bool
    {
        return $this->isActiveStudent($utilisateur);
    }

    public function register(Utilisateur $utilisateur): bool
    {
        return $this->isActiveStudent($utilisateur);
    }

    public function cancel(Utilisateur $utilisateur, ?Inscription $inscription = null): bool
    {
        if (! $this->isActiveStudent($utilisateur)) {
            return false;
        }

        if ($inscription !== null && $inscription->utilisateur_id !== $utilisateur->id) {
            return false;
        }

        return true;
    }

    public function viewPaymentsForTreasury(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && $utilisateur->role === Role::TRESORIER;
    }

    public function confirmPayment(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && $utilisateur->role === Role::TRESORIER;
    }

    public function viewEventRegistrationsForManagement(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && in_array($utilisateur->role, [Role::PRESIDENT, Role::SECRETAIRE], true);
    }

    private function isActiveStudent(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && $utilisateur->role === Role::ETUDIANT;
    }
}
