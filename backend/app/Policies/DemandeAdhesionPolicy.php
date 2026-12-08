<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\DemandeAdhesion;
use App\Models\Utilisateur;

class DemandeAdhesionPolicy
{
    public function viewAny(Utilisateur $utilisateur): bool
    {
        return $this->canManageMemberships($utilisateur);
    }

    public function view(Utilisateur $utilisateur, DemandeAdhesion $demandeAdhesion): bool
    {
        return $this->canManageMemberships($utilisateur);
    }

    public function accept(Utilisateur $utilisateur, DemandeAdhesion $demandeAdhesion): bool
    {
        return $this->canManageMemberships($utilisateur);
    }

    public function refuse(Utilisateur $utilisateur, DemandeAdhesion $demandeAdhesion): bool
    {
        return $this->canManageMemberships($utilisateur);
    }

    private function canManageMemberships(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && in_array($utilisateur->role, [
                Role::ADMINISTRATEUR,
                Role::PRESIDENT,
                Role::SECRETAIRE,
            ], true);
    }
}
