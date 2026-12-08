<?php

namespace Tests\Feature\DemandeAdhesion;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutDemande;
use App\Models\DemandeAdhesion;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemandeAdhesionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function createBoardUser(Role $role, string $email): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'Bureau',
            'prenom' => $role->value,
            'email' => $email,
            'mot_de_passe' => 'AgoraLyon2026',
            'role' => $role,
            'statut_adhesion' => $role === Role::ADMINISTRATEUR ? null : StatutAdhesion::ACTIVE,
        ]);
    }

    public function test_public_can_submit_valid_membership_request_without_creating_user(): void
    {
        $response = $this->postJson('/api/demandes-adhesion', [
            'nom' => 'Bernard',
            'prenom' => 'Chloé',
            'email' => 'Chloe.Bernard@univ-lyon2.fr',
            'numero_etudiant' => '22610517',
        ]);

        $response->assertCreated()
            ->assertJsonPath('demande.email', 'chloe.bernard@univ-lyon2.fr')
            ->assertJsonPath('demande.numero_etudiant', '22610517')
            ->assertJsonPath('demande.statut', 'EN_ATTENTE');

        $this->assertDatabaseHas('demandes_adhesion', [
            'email' => 'chloe.bernard@univ-lyon2.fr',
            'numero_etudiant' => '22610517',
            'statut' => StatutDemande::EN_ATTENTE->value,
        ]);

        // Aucun compte Utilisateur ne doit être créé avant acceptation
        $this->assertDatabaseCount('utilisateurs', 0);
    }

    public function test_invalid_membership_request_returns_422(): void
    {
        $response = $this->postJson('/api/demandes-adhesion', [
            'nom' => '',
            'prenom' => '',
            'email' => 'email-invalide',
            'numero_etudiant' => '1234',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['nom', 'prenom', 'email', 'numero_etudiant']);
    }

    public function test_duplicate_pending_active_and_revoked_requests_are_blocked_but_reapplication_after_refusal_is_allowed(): void
    {
        // 1. Doublon EN_ATTENTE (même e-mail ou même numéro étudiant)
        $this->postJson('/api/demandes-adhesion', [
            'nom' => 'Petit',
            'prenom' => 'Hugo',
            'email' => 'hugo.petit@univ-lyon2.fr',
            'numero_etudiant' => '22610893',
        ])->assertCreated();

        $this->postJson('/api/demandes-adhesion', [
            'nom' => 'Petit',
            'prenom' => 'Hugo',
            'email' => 'hugo.petit@univ-lyon2.fr',
            'numero_etudiant' => '22619999',
        ])->assertStatus(409)->assertJsonPath('code', 'ALREADY_PENDING');

        $this->postJson('/api/demandes-adhesion', [
            'nom' => 'Autre',
            'prenom' => 'Candidat',
            'email' => 'autre@univ-lyon2.fr',
            'numero_etudiant' => '22610893',
        ])->assertStatus(409)->assertJsonPath('code', 'ALREADY_PENDING');

        // 2. Membre déjà actif -> 409 ALREADY_ACTIVE_MEMBER
        Utilisateur::create([
            'nom' => 'Laurent',
            'prenom' => 'Manon',
            'email' => 'manon@univ-lyon2.fr',
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => '22610482',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);

        $this->postJson('/api/demandes-adhesion', [
            'nom' => 'Laurent',
            'prenom' => 'Manon',
            'email' => 'manon@univ-lyon2.fr',
            'numero_etudiant' => '22610482',
        ])->assertStatus(409)->assertJsonPath('code', 'ALREADY_ACTIVE_MEMBER');

        // 3. Membre révoqué -> 409 REVOKED_MEMBER
        Utilisateur::create([
            'nom' => 'Lefèvre',
            'prenom' => 'Sarah',
            'email' => 'sarah@univ-lyon2.fr',
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => '22410127',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::REVOQUEE,
            'motif_revocation' => 'Charte non respectée.',
            'date_revocation' => now(),
        ]);

        $this->postJson('/api/demandes-adhesion', [
            'nom' => 'Lefèvre',
            'prenom' => 'Sarah',
            'email' => 'sarah@univ-lyon2.fr',
            'numero_etudiant' => '22410127',
        ])->assertStatus(409)->assertJsonPath('code', 'REVOKED_MEMBER');

        // 4. Réadhésion après REFUSEE -> autorisée sans écraser l'historique REFUSEE
        DemandeAdhesion::create([
            'nom' => 'Roux',
            'prenom' => 'Lucas',
            'email' => 'lucas.roux@univ-lyon2.fr',
            'numero_etudiant' => '22610714',
            'date_demande' => now()->subDays(5),
            'statut' => StatutDemande::REFUSEE,
        ]);

        $this->postJson('/api/demandes-adhesion', [
            'nom' => 'Roux',
            'prenom' => 'Lucas',
            'email' => 'lucas.roux@univ-lyon2.fr',
            'numero_etudiant' => '22610714',
        ])->assertCreated()->assertJsonPath('demande.statut', 'EN_ATTENTE');

        $this->assertSame(
            2,
            DemandeAdhesion::where('email', 'lucas.roux@univ-lyon2.fr')->count()
        );
    }

    public function test_president_can_accept_request_and_student_account_is_created_atomically(): void
    {
        $president = $this->createBoardUser(Role::PRESIDENT, 'emma@univ-lyon2.fr');

        $demande = DemandeAdhesion::create([
            'nom' => 'Robert',
            'prenom' => 'Inès',
            'email' => 'ines.robert@univ-lyon2.fr',
            'numero_etudiant' => '22610641',
            'date_demande' => now(),
            'statut' => StatutDemande::EN_ATTENTE,
        ]);

        Sanctum::actingAs($president);

        $response = $this->postJson("/api/demandes-adhesion/{$demande->id}/accepter", [
            'mot_de_passe' => 'NouveauPass2026!',
        ]);

        $response->assertOk()
            ->assertJsonPath('demande.statut', 'ACCEPTEE')
            ->assertJsonPath('utilisateur.email', 'ines.robert@univ-lyon2.fr')
            ->assertJsonPath('utilisateur.role', 'ETUDIANT')
            ->assertJsonPath('utilisateur.statut_adhesion', 'ACTIVE')
            ->assertJsonPath('utilisateur.demande_adhesion_id', $demande->id)
            ->assertJsonMissingPath('utilisateur.mot_de_passe');

        $etudiant = Utilisateur::where('email', 'ines.robert@univ-lyon2.fr')->first();
        $this->assertNotNull($etudiant);
        $this->assertTrue(Hash::check('NouveauPass2026!', $etudiant->mot_de_passe));
        $this->assertSame($demande->id, $etudiant->demande_adhesion_id);

        // Impossible d'accepter deux fois la même demande
        $this->postJson("/api/demandes-adhesion/{$demande->id}/accepter")
            ->assertStatus(409)
            ->assertJsonPath('code', 'ALREADY_PROCESSED');
    }

    public function test_secretary_can_refuse_request_with_mandatory_reason_and_no_user_is_created(): void
    {
        $secretaire = $this->createBoardUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr');

        $demande = DemandeAdhesion::create([
            'nom' => 'Durand',
            'prenom' => 'Léo',
            'email' => 'leo.durand@univ-lyon2.fr',
            'numero_etudiant' => '22610777',
            'date_demande' => now(),
            'statut' => StatutDemande::EN_ATTENTE,
        ]);

        Sanctum::actingAs($secretaire);

        // Sans motif -> 422
        $this->postJson("/api/demandes-adhesion/{$demande->id}/refuser", ['motif' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['motif']);

        // Avec motif -> 200 REFUSEE, motif persisté en base, aucun compte créé
        $motifRefus = 'Certificat de scolarité manquant.';
        $this->postJson("/api/demandes-adhesion/{$demande->id}/refuser", [
            'motif' => $motifRefus,
        ])->assertOk()
            ->assertJsonPath('demande.statut', 'REFUSEE')
            ->assertJsonPath('demande.motif_refus', $motifRefus);

        $this->assertDatabaseHas('demandes_adhesion', [
            'id' => $demande->id,
            'statut' => StatutDemande::REFUSEE->value,
            'motif_refus' => $motifRefus,
        ]);

        // Relecture via l'API : le motif de refus réapparaît bien depuis la base
        $this->getJson('/api/demandes-adhesion?statut=REFUSEE')
            ->assertOk()
            ->assertJsonPath('demandes.0.id', $demande->id)
            ->assertJsonPath('demandes.0.motif_refus', $motifRefus);

        $this->getJson("/api/demandes-adhesion/{$demande->id}")
            ->assertOk()
            ->assertJsonPath('demande.motif_refus', $motifRefus);

        $this->assertDatabaseMissing('utilisateurs', ['email' => 'leo.durand@univ-lyon2.fr']);

        // Impossible de refuser une demande déjà traitée
        $this->postJson("/api/demandes-adhesion/{$demande->id}/refuser", [
            'motif' => 'Deuxième tentative.',
        ])->assertStatus(409)->assertJsonPath('code', 'ALREADY_PROCESSED');
    }

    public function test_role_authorizations_are_enforced_on_membership_requests_endpoints(): void
    {
        $etudiant = $this->createBoardUser(Role::ETUDIANT, 'etudiant@univ-lyon2.fr');
        $tresorier = $this->createBoardUser(Role::TRESORIER, 'tresorier@univ-lyon2.fr');
        $admin = $this->createBoardUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $president = $this->createBoardUser(Role::PRESIDENT, 'president@univ-lyon2.fr');
        $secretaire = $this->createBoardUser(Role::SECRETAIRE, 'secretaire@univ-lyon2.fr');

        $demande = DemandeAdhesion::create([
            'nom' => 'Test',
            'prenom' => 'Candidat',
            'email' => 'candidat@univ-lyon2.fr',
            'numero_etudiant' => '22610111',
            'date_demande' => now(),
            'statut' => StatutDemande::EN_ATTENTE,
        ]);

        // Non authentifié -> 401
        $this->getJson('/api/demandes-adhesion')->assertStatus(401);

        // Étudiant -> 403
        Sanctum::actingAs($etudiant);
        $this->getJson('/api/demandes-adhesion')->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->postJson("/api/demandes-adhesion/{$demande->id}/accepter")->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');

        // Trésorier -> 403
        Sanctum::actingAs($tresorier);
        $this->getJson('/api/demandes-adhesion')->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->postJson("/api/demandes-adhesion/{$demande->id}/refuser", ['motif' => 'Test'])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');

        // Administrateur -> 403 FORBIDDEN_ROLE sur la gestion quotidienne des demandes
        Sanctum::actingAs($admin);
        $this->getJson('/api/demandes-adhesion')->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->getJson("/api/demandes-adhesion/{$demande->id}")->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->postJson("/api/demandes-adhesion/{$demande->id}/accepter")->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->postJson("/api/demandes-adhesion/{$demande->id}/refuser", ['motif' => 'Test'])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');

        // Président et Secrétaire -> 200
        Sanctum::actingAs($president);
        $this->getJson('/api/demandes-adhesion')
            ->assertOk()
            ->assertJsonPath('counts.pending', 1);

        Sanctum::actingAs($secretaire);
        $this->getJson('/api/demandes-adhesion')
            ->assertOk()
            ->assertJsonPath('counts.pending', 1);
    }
}
