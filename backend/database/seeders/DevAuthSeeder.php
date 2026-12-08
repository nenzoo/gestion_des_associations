<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutDemande;
use App\Models\DemandeAdhesion;
use App\Models\Utilisateur;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Seeder idempotent de développement local pour tester les rôles et workflows
 * dans Docker MySQL (jamais exécuté automatiquement en production).
 */
class DevAuthSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Administrateur (sans demande d'adhésion ni statut d'adhésion)
        Utilisateur::firstOrCreate(
            ['email' => 'admin@clubmanager.fr'],
            [
                'nom' => 'Admin',
                'prenom' => 'Système',
                'mot_de_passe' => 'AgoraLyon2026',
                'role' => Role::ADMINISTRATEUR,
                'statut_adhesion' => null,
                'numero_etudiant' => null,
                'demande_adhesion_id' => null,
            ]
        );

        // 2. Membres du bureau (Présidente, Secrétaire, Trésorier)
        Utilisateur::firstOrCreate(
            ['email' => 'emma.martin@univ-lyon2.fr'],
            [
                'nom' => 'Martin',
                'prenom' => 'Emma',
                'mot_de_passe' => 'AgoraLyon2026',
                'numero_etudiant' => '22510101',
                'role' => Role::PRESIDENT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
            ]
        );

        Utilisateur::firstOrCreate(
            ['email' => 'lea.moreau@univ-lyon2.fr'],
            [
                'nom' => 'Moreau',
                'prenom' => 'Léa',
                'mot_de_passe' => 'AgoraLyon2026',
                'numero_etudiant' => '22510240',
                'role' => Role::SECRETAIRE,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
            ]
        );

        Utilisateur::firstOrCreate(
            ['email' => 'adam.benali@univ-lyon2.fr'],
            [
                'nom' => 'Benali',
                'prenom' => 'Adam',
                'mot_de_passe' => 'AgoraLyon2026',
                'numero_etudiant' => '22510851',
                'role' => Role::TRESORIER,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
            ]
        );

        // 3. Étudiante active liée à une demande acceptée
        $demandeManon = DemandeAdhesion::firstOrCreate(
            ['email' => 'manon.laurent@univ-lyon2.fr', 'statut' => StatutDemande::ACCEPTEE],
            [
                'nom' => 'Laurent',
                'prenom' => 'Manon',
                'numero_etudiant' => '22610482',
                'date_demande' => Carbon::parse('2026-09-10 10:00:00'),
            ]
        );

        Utilisateur::firstOrCreate(
            ['email' => 'manon.laurent@univ-lyon2.fr'],
            [
                'nom' => 'Laurent',
                'prenom' => 'Manon',
                'mot_de_passe' => 'AgoraLyon2026',
                'numero_etudiant' => '22610482',
                'role' => Role::ETUDIANT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
                'demande_adhesion_id' => $demandeManon->id,
            ]
        );

        // 4. Étudiante révoquée liée à une demande acceptée
        $demandeSarah = DemandeAdhesion::firstOrCreate(
            ['email' => 'sarah.lefevre@univ-lyon2.fr', 'statut' => StatutDemande::ACCEPTEE],
            [
                'nom' => 'Lefèvre',
                'prenom' => 'Sarah',
                'numero_etudiant' => '22410127',
                'date_demande' => Carbon::parse('2026-09-12 09:30:00'),
            ]
        );

        Utilisateur::firstOrCreate(
            ['email' => 'sarah.lefevre@univ-lyon2.fr'],
            [
                'nom' => 'Lefèvre',
                'prenom' => 'Sarah',
                'mot_de_passe' => 'AgoraLyon2026',
                'numero_etudiant' => '22410127',
                'role' => Role::ETUDIANT,
                'statut_adhesion' => StatutAdhesion::REVOQUEE,
                'motif_revocation' => 'Non-respect de la charte associative.',
                'date_revocation' => Carbon::parse('2026-11-02 15:00:00'),
                'demande_adhesion_id' => $demandeSarah->id,
            ]
        );

        // 5. Demandes en attente & refusée pour tester le tableau de gestion
        DemandeAdhesion::firstOrCreate(
            ['email' => 'chloe.bernard@univ-lyon2.fr', 'statut' => StatutDemande::EN_ATTENTE],
            [
                'nom' => 'Bernard',
                'prenom' => 'Chloé',
                'numero_etudiant' => '22610517',
                'date_demande' => Carbon::parse('2026-11-06 11:00:00'),
            ]
        );

        DemandeAdhesion::firstOrCreate(
            ['email' => 'hugo.petit@univ-lyon2.fr', 'statut' => StatutDemande::EN_ATTENTE],
            [
                'nom' => 'Petit',
                'prenom' => 'Hugo',
                'numero_etudiant' => '22610893',
                'date_demande' => Carbon::parse('2026-11-07 14:20:00'),
            ]
        );

        DemandeAdhesion::firstOrCreate(
            ['email' => 'lucas.roux@univ-lyon2.fr', 'statut' => StatutDemande::REFUSEE],
            [
                'nom' => 'Roux',
                'prenom' => 'Lucas',
                'numero_etudiant' => '22610714',
                'date_demande' => Carbon::parse('2026-11-04 16:45:00'),
                'motif_refus' => 'Certificat de scolarité Lyon 2 non conforme.',
            ]
        );
    }
}
