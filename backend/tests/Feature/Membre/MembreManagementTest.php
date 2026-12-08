<?php

namespace Tests\Feature\Membre;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\Utilisateur;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MembreManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(Role $role, string $email, ?StatutAdhesion $statut = StatutAdhesion::ACTIVE, ?string $numero = null): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'Nom'.$role->value,
            'prenom' => 'Prenom',
            'email' => $email,
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => $numero,
            'role' => $role,
            'statut_adhesion' => $role === Role::ADMINISTRATEUR ? null : $statut,
        ]);
    }

    public function test_president_and_secretary_can_list_and_inspect_members_while_student_and_treasurer_are_forbidden(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr', null);
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', StatutAdhesion::ACTIVE, '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', StatutAdhesion::ACTIVE, '22510240');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', StatutAdhesion::ACTIVE, '22510851');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', StatutAdhesion::ACTIVE, '22610482');

        // Étudiant -> 403
        Sanctum::actingAs($etudiant);
        $this->getJson('/api/membres')->assertStatus(403);

        // Trésorier -> 403
        Sanctum::actingAs($tresorier);
        $this->getJson('/api/membres')->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');

        // Administrateur -> 403 FORBIDDEN_ROLE sur la gestion quotidienne des membres
        Sanctum::actingAs($admin);
        $this->getJson('/api/membres')->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->getJson("/api/membres/{$etudiant->id}")->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->postJson("/api/membres/{$etudiant->id}/revoquer", ['motif_revocation' => 'Test admin interdit.'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->postJson("/api/membres/{$etudiant->id}/reactiver")
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN_ROLE');

        // Présidente -> 200 (l'administrateur n'est pas listé dans l'annuaire des membres)
        Sanctum::actingAs($president);
        $this->getJson('/api/membres')
            ->assertOk()
            ->assertJsonPath('counts.active', 4)
            ->assertJsonPath('counts.revoked', 0)
            ->assertJsonMissing(['email' => $admin->email]);

        // Secrétaire peut consulter un étudiant mais pas l'administrateur
        Sanctum::actingAs($secretaire);
        $this->getJson("/api/membres/{$etudiant->id}")
            ->assertOk()
            ->assertJsonPath('membre.email', $etudiant->email)
            ->assertJsonMissingPath('membre.mot_de_passe');

        $this->getJson("/api/membres/{$admin->id}")
            ->assertStatus(403);
    }

    public function test_revoking_member_requires_reason_cancels_only_future_active_inscriptions_and_preserves_past_history(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', StatutAdhesion::ACTIVE, '22510101');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', StatutAdhesion::ACTIVE, '22610482');

        $evenementFutur = Evenement::create([
            'titre' => 'Atelier CV & café',
            'description' => 'Session CV future.',
            'date_evenement' => now()->addDays(10),
            'lieu' => 'Salle B204',
            'capacite_max' => 30,
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);

        $evenementPasse = Evenement::create([
            'titre' => 'Soirée de rentrée',
            'description' => 'Événement déjà passé.',
            'date_evenement' => now()->subDays(15),
            'lieu' => 'Campus Berges',
            'capacite_max' => 100,
            'statut' => StatutEvenement::TERMINE,
            'utilisateur_id' => $president->id,
        ]);

        $inscriptionFuture = Inscription::create([
            'date_inscription' => now()->subDay(),
            'statut' => StatutInscription::ACTIVE,
            'utilisateur_id' => $etudiant->id,
            'evenement_id' => $evenementFutur->id,
        ]);

        $inscriptionPassee = Inscription::create([
            'date_inscription' => now()->subDays(20),
            'statut' => StatutInscription::ACTIVE,
            'utilisateur_id' => $etudiant->id,
            'evenement_id' => $evenementPasse->id,
        ]);

        Sanctum::actingAs($president);

        // Motif manquant -> 422
        $this->postJson("/api/membres/{$etudiant->id}/revoquer", ['motif_revocation' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['motif_revocation']);

        // Révocation valide -> 200
        $motif = 'Non-respect répété de la charte associative.';
        $response = $this->postJson("/api/membres/{$etudiant->id}/revoquer", [
            'motif_revocation' => $motif,
        ]);

        $response->assertOk()
            ->assertJsonPath('membre.statut_adhesion', 'REVOQUEE')
            ->assertJsonPath('membre.motif_revocation', $motif)
            ->assertJsonPath('cancelled_inscriptions_count', 1);

        $freshEtudiant = $etudiant->fresh();
        $this->assertSame(StatutAdhesion::REVOQUEE, $freshEtudiant->statut_adhesion);
        $this->assertSame($motif, $freshEtudiant->motif_revocation);
        $this->assertNotNull($freshEtudiant->date_revocation);

        // Inscription future annulée (sans suppression physique), inscription passée intacte
        $this->assertSame(StatutInscription::ANNULEE, $inscriptionFuture->fresh()->statut);
        $this->assertSame(StatutInscription::ACTIVE, $inscriptionPassee->fresh()->statut);

        // Impossible de révoquer deux fois
        $this->postJson("/api/membres/{$etudiant->id}/revoquer", [
            'motif_revocation' => 'Deuxième tentative.',
        ])->assertStatus(409)->assertJsonPath('code', 'ALREADY_REVOKED');
    }

    public function test_board_members_and_admin_cannot_be_revoked(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', StatutAdhesion::ACTIVE, '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', StatutAdhesion::ACTIVE, '22510240');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', StatutAdhesion::ACTIVE, '22510851');
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr', null);

        Sanctum::actingAs($president);

        foreach ([$president, $secretaire, $tresorier, $admin] as $protectedUser) {
            $this->postJson("/api/membres/{$protectedUser->id}/revoquer", [
                'motif_revocation' => 'Tentative interdite sur compte protégé.',
            ])->assertStatus(403)
                ->assertJsonPath('code', 'BOARD_MEMBER_PROTECTED');
        }
    }

    public function test_reactivating_revoked_member_restores_active_status_and_preserves_revocation_history(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', StatutAdhesion::ACTIVE, '22510101');
        $dateRevocation = Carbon::parse('2026-11-02 15:00:00');
        $motif = 'Radiation temporaire décidée en bureau.';

        $etudiant = Utilisateur::create([
            'nom' => 'Lefèvre',
            'prenom' => 'Sarah',
            'email' => 'sarah.react@univ-lyon2.fr',
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => '22410127',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::REVOQUEE,
            'motif_revocation' => $motif,
            'date_revocation' => $dateRevocation,
        ]);

        Sanctum::actingAs($president);

        $response = $this->postJson("/api/membres/{$etudiant->id}/reactiver");

        $response->assertOk()
            ->assertJsonPath('membre.statut_adhesion', 'ACTIVE')
            ->assertJsonPath('membre.motif_revocation', $motif);

        $fresh = $etudiant->fresh();
        $this->assertSame(StatutAdhesion::ACTIVE, $fresh->statut_adhesion);
        $this->assertSame($motif, $fresh->motif_revocation);
        $this->assertTrue($dateRevocation->equalTo($fresh->date_revocation));

        // Impossible de réactiver un membre déjà actif
        $this->postJson("/api/membres/{$etudiant->id}/reactiver")
            ->assertStatus(409)
            ->assertJsonPath('code', 'NOT_REVOKED');
    }
}
