<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\OperationFinanciere;
use App\Models\Utilisateur;

class OperationFinancierePolicy
{
    public function viewAny(Utilisateur $utilisateur): bool
    {
        return $this->canViewTreasury($utilisateur);
    }

    public function view(Utilisateur $utilisateur, OperationFinanciere $operation): bool
    {
        return $this->canViewTreasury($utilisateur);
    }

    public function create(Utilisateur $utilisateur): bool
    {
        return $this->canManageTreasury($utilisateur);
    }

    public function update(Utilisateur $utilisateur, OperationFinanciere $operation): bool
    {
        return $this->canManageTreasury($utilisateur);
    }

    public function delete(Utilisateur $utilisateur, OperationFinanciere $operation): bool
    {
        return $this->canManageTreasury($utilisateur);
    }

    private function canViewTreasury(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && in_array($utilisateur->role, [
                Role::TRESORIER,
                Role::PRESIDENT,
            ], true);
    }

    private function canManageTreasury(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && $utilisateur->role === Role::TRESORIER;
    }
}
