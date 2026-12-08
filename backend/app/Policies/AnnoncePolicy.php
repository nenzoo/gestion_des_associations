<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Annonce;
use App\Models\Utilisateur;

class AnnoncePolicy
{
    public function viewAny(?Utilisateur $utilisateur): bool
    {
        return true;
    }

    public function view(?Utilisateur $utilisateur, Annonce $annonce): bool
    {
        return true;
    }

    public function create(Utilisateur $utilisateur): bool
    {
        return $this->canManageAnnouncements($utilisateur);
    }

    public function update(Utilisateur $utilisateur, Annonce $annonce): bool
    {
        return $this->canManageAnnouncements($utilisateur);
    }

    public function delete(Utilisateur $utilisateur, Annonce $annonce): bool
    {
        return $this->canManageAnnouncements($utilisateur);
    }

    private function canManageAnnouncements(Utilisateur $utilisateur): bool
    {
        return $utilisateur->isActiveMember()
            && in_array($utilisateur->role, [
                Role::PRESIDENT,
                Role::SECRETAIRE,
            ], true);
    }
}
