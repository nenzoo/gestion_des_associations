<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Evenement;
use App\Models\Utilisateur;

class EvenementPolicy
{
    public function view(?Utilisateur $utilisateur, Evenement $evenement): bool
    {
        if (! $evenement->isDraft()) {
            return true;
        }

        return $utilisateur !== null && $this->canManageEvents($utilisateur);
    }

    public function viewAnyManagement(Utilisateur $utilisateur): bool
    {
        return $this->canManageEvents($utilisateur);
    }

    public function create(Utilisateur $utilisateur): bool
    {
        return $this->canManageEvents($utilisateur);
    }

    public function update(Utilisateur $utilisateur, Evenement $evenement): bool
    {
        return $this->canManageEvents($utilisateur);
    }

    public function cancel(Utilisateur $utilisateur, Evenement $evenement): bool
    {
        return $this->canManageEvents($utilisateur);
    }

    public function delete(Utilisateur $utilisateur, Evenement $evenement): bool
    {
        return $this->canManageEvents($utilisateur);
    }

    private function canManageEvents(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && in_array($utilisateur->role, [
                Role::PRESIDENT,
                Role::SECRETAIRE,
            ], true);
    }
}
