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
        if ($cible->isAdmin()) {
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

    public function viewAdminAccess(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isAdmin();
    }

    public function createInitialPresident(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isAdmin();
    }

    public function manageBoardAccess(Utilisateur $utilisateur, Utilisateur $cible): bool
    {
        return $utilisateur->isAdmin() && $cible->isBoardMember();
    }

    private function canManageMembers(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && in_array($utilisateur->role, [
                Role::PRESIDENT,
                Role::SECRETAIRE,
            ], true);
    }
}
