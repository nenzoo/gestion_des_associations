<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Utilisateur;

class UtilisateurPolicy
{
    public function viewAny(Utilisateur $utilisateur): bool
    {
        return $this->canManageMembers($utilisateur);
    }

    public function view(Utilisateur $utilisateur, Utilisateur $cible): bool
    {
        if ($cible->isAdmin() && ! $utilisateur->isAdmin()) {
            return false;
        }

        return $this->canManageMembers($utilisateur);
    }

    public function revoke(Utilisateur $utilisateur, Utilisateur $cible): bool
    {
        return $this->canManageMembers($utilisateur);
    }

    public function reactivate(Utilisateur $utilisateur, Utilisateur $cible): bool
    {
        return $this->canManageMembers($utilisateur);
    }

    private function canManageMembers(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && in_array($utilisateur->role, [
                Role::ADMINISTRATEUR,
                Role::PRESIDENT,
                Role::SECRETAIRE,
            ], true);
    }
}
