<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Models\Utilisateur;

class InstitutionalEmailService
{
    /**
     * Retourne l'adresse institutionnelle configurée pour un rôle officiel,
     * ou null pour un membre ordinaire (ETUDIANT).
     */
    public function emailForRole(Role $role): ?string
    {
        if ($role === Role::ETUDIANT) {
            return null;
        }

        /** @var array<string, string> $mapping */
        $mapping = (array) config('elite.institutional_emails', []);
        $address = $mapping[$role->value] ?? null;

        return is_string($address) && trim($address) !== ''
            ? mb_strtolower(trim($address))
            : null;
    }

    /**
     * Retourne la liste des adresses institutionnelles réservées aux fonctions officielles.
     *
     * @return list<string>
     */
    public function reservedInstitutionalEmails(): array
    {
        /** @var array<string, string> $mapping */
        $mapping = (array) config('elite.institutional_emails', []);

        return array_values(array_unique(array_map(
            fn (string $addr): string => mb_strtolower(trim($addr)),
            array_filter($mapping, fn (mixed $addr): bool => is_string($addr) && trim($addr) !== '')
        )));
    }

    public function isReservedInstitutionalEmail(string $email): bool
    {
        return in_array(mb_strtolower(trim($email)), $this->reservedInstitutionalEmails(), true);
    }

    /**
     * Résout dynamiquement l'adresse institutionnelle d'un utilisateur :
     * - ETUDIANT : jamais d'adresse institutionnelle (null).
     * - ADMINISTRATEUR : admin@uiz.ma.
     * - PRESIDENT / SECRETAIRE / TRESORIER : uniquement si le compte est
     *   actuellement titulaire actif de la fonction (compte_actif = true,
     *   statut_adhesion = ACTIVE, date_fin_mandat = null).
     *   Un ancien président (date_fin_mandat non nul) ou un responsable
     *   désactivé/remplacé ne détient plus l'adresse institutionnelle.
     */
    public function resolveForUser(Utilisateur $user): ?string
    {
        if ($user->role === Role::ETUDIANT) {
            return null;
        }

        if ($user->isAdmin()) {
            return $this->emailForRole(Role::ADMINISTRATEUR);
        }

        if (! $user->isBoardMember()) {
            return null;
        }

        if ($user->hasEndedMandate() || ! $user->isActiveMember()) {
            return null;
        }

        return $this->emailForRole($user->role);
    }

    /**
     * Retourne le titulaire actif actuel pour une fonction officielle donnée,
     * ou null si le poste est vacant ou désactivé.
     */
    public function resolveCurrentHolder(Role $role): ?Utilisateur
    {
        if ($role === Role::ETUDIANT) {
            return null;
        }

        if ($role === Role::ADMINISTRATEUR) {
            return Utilisateur::query()
                ->where('role', Role::ADMINISTRATEUR)
                ->orderBy('id')
                ->first();
        }

        return Utilisateur::query()
            ->where('role', $role)
            ->where('compte_actif', true)
            ->whereNull('date_fin_mandat')
            ->where('statut_adhesion', StatutAdhesion::ACTIVE)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Liste publique des adresses institutionnelles des postes actuellement occupés.
     * N'expose jamais aucune adresse personnelle ni identité privée.
     *
     * @return list<array{role: string, role_label: string, email_institutionnel: string}>
     */
    public function listPublicOccupiedContacts(): array
    {
        $publicOfficeLabels = [
            Role::PRESIDENT->value => 'Présidence',
            Role::SECRETAIRE->value => 'Secrétariat',
            Role::TRESORIER->value => 'Trésorerie',
            Role::ADMINISTRATEUR->value => 'Administration',
        ];

        $contacts = [];
        foreach ([Role::PRESIDENT, Role::SECRETAIRE, Role::TRESORIER, Role::ADMINISTRATEUR] as $role) {
            $email = $this->emailForRole($role);
            if ($email === null) {
                continue;
            }

            if ($this->resolveCurrentHolder($role) === null) {
                continue;
            }

            $contacts[] = [
                'role' => $role->value,
                'role_label' => $publicOfficeLabels[$role->value] ?? $role->value,
                'email_institutionnel' => $email,
            ];
        }

        return $contacts;
    }
}
