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

    private function isActiveStudent(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && $utilisateur->role === Role::ETUDIANT;
    }
}
