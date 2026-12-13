<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Models\Annonce;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPresidentChangeTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(
        Role $role,
        string $email,
        ?string $numero = null,
        ?StatutAdhesion $statut = StatutAdhesion::ACTIVE,
        bool $compteActif = true,
    ): Utilisateur {
        return Utilisateur::create([
            'nom' => 'Nom'.$role->value,
            'prenom' => 'Prenom',
            'email' => $email,
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => $numero,
            'role' => $role,
            'statut_adhesion' => $role === Role::ADMINISTRATEUR ? null : $statut,
            'compte_actif' => $compteActif,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function spaHeaders(): array
    {
        return [
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/connexion',
            'Accept' => 'application/json',
        ];
    }

    public function test_president_change_endpoints_are_strictly_restricted_to_administrateur(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510240');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', '22510851');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', '22610482');

        $this->getJson('/api/admin/candidats-presidence')->assertUnauthorized();
        $this->postJson('/api/admin/president/changer', [
            'nouveau_president_id' => $etudiant->id,
        ])->assertUnauthorized();

        foreach ([$president, $secretaire, $tresorier, $etudiant] as $nonAdmin) {
            Sanctum::actingAs($nonAdmin);
            $this->getJson('/api/admin/candidats-presidence')
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->postJson('/api/admin/president/changer', [
                'nouveau_president_id' => $etudiant->id,
            ])->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        }

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/candidats-presidence')
            ->assertOk()
            ->assertJsonCount(1, 'candidats')
            ->assertJsonPath('candidats.0.id', $etudiant->id);
    }

    public function test_eligible_candidates_exclude_revoked_disabled_pending_activation_and_non_students(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510240');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', '22510851');

        $eligible = $this->createUser(Role::ETUDIANT, 'eligible@univ-lyon2.fr', '22610001');
        $revoked = $this->createUser(Role::ETUDIANT, 'revoked@univ-lyon2.fr', '22610002', StatutAdhesion::REVOQUEE);
        $disabled = $this->createUser(Role::ETUDIANT, 'disabled@univ-lyon2.fr', '22610003', StatutAdhesion::ACTIVE, false);
        $pendingActivation = $this->createUser(Role::ETUDIANT, 'pending@univ-lyon2.fr', '22610004');
        Password::broker()->createToken($pendingActivation);

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/candidats-presidence')
            ->assertOk()
            ->assertJsonCount(1, 'candidats')
            ->assertJsonPath('candidats.0.id', $eligible->id);

        // Rejets explicites côté POST /api/admin/president/changer
        $this->postJson('/api/admin/president/changer', ['nouveau_president_id' => $secretaire->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'CANDIDATE_NOT_STUDENT');

        $this->postJson('/api/admin/president/changer', ['nouveau_president_id' => $tresorier->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'CANDIDATE_NOT_STUDENT');

        $this->postJson('/api/admin/president/changer', ['nouveau_president_id' => $admin->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'CANDIDATE_NOT_STUDENT');

        $this->postJson('/api/admin/president/changer', ['nouveau_president_id' => $revoked->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'CANDIDATE_MEMBERSHIP_NOT_ACTIVE');

        $this->postJson('/api/admin/president/changer', ['nouveau_president_id' => $disabled->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'CANDIDATE_ACCOUNT_DISABLED');

        $this->postJson('/api/admin/president/changer', ['nouveau_president_id' => $pendingActivation->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'CANDIDATE_PENDING_ACTIVATION');
    }

    public function test_presidency_handover_preserves_history_disables_former_permanently_and_updates_status_and_directory(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $oldPresident = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510240');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', '22510851');
        $student = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', '22610482');

        // Historiques liés à l'ancienne présidente et à la candidate
        $evenement = Evenement::create([
            'titre' => 'Gala historique',
            'description' => 'Créé par l’ancienne présidente.',
            'date_evenement' => now()->addDays(12),
            'lieu' => 'La Sucrière',
            'categorie' => 'Soirée',
            'capacite_max' => 100,
            'tarif' => '10.00',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $oldPresident->id,
        ]);

        $annonce = Annonce::create([
            'titre' => 'Annonce historique',
            'categorie' => 'Vie associative',
            'contenu' => 'Annonce publiée avant le changement de présidence.',
            'date_publication' => now()->subDays(2),
            'utilisateur_id' => $oldPresident->id,
        ]);

        $inscription = Inscription::create([
            'date_inscription' => now()->subDay(),
            'statut' => StatutInscription::ACTIVE,
            'utilisateur_id' => $student->id,
            'evenement_id' => $evenement->id,
        ]);

        $oldPresident->forceFill(['remember_token' => 'old-pres-token'])->save();
        $student->forceFill(['remember_token' => 'old-student-token'])->save();
        $initialUsersCount = Utilisateur::count();

        // Exécution du changement de présidence par l'Admin
        Sanctum::actingAs($admin);
        $response = $this->postJson('/api/admin/president/changer', [
            'nouveau_president_id' => $student->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('ancien_president.id', $oldPresident->id)
            ->assertJsonPath('ancien_president.role', 'PRESIDENT')
            ->assertJsonPath('ancien_president.statut_adhesion', 'ACTIVE')
            ->assertJsonPath('ancien_president.compte_actif', false)
            ->assertJsonPath('ancien_president.est_ancien_president', true)
            ->assertJsonPath('nouveau_president.id', $student->id)
            ->assertJsonPath('nouveau_president.role', 'PRESIDENT')
            ->assertJsonPath('nouveau_president.statut_adhesion', 'ACTIVE')
            ->assertJsonPath('nouveau_president.compte_actif', true)
            ->assertJsonPath('nouveau_president.est_ancien_president', false);

        // Aucun compte créé ni supprimé, Secrétaire et Trésorier inchangés
        $this->assertSame($initialUsersCount, Utilisateur::count());
        $this->assertSame(Role::SECRETAIRE, $secretaire->fresh()->role);
        $this->assertTrue($secretaire->fresh()->isAccountActive());
        $this->assertSame(Role::TRESORIER, $tresorier->fresh()->role);
        $this->assertTrue($tresorier->fresh()->isAccountActive());

        // Tokens remember invalidés
        $this->assertNull($oldPresident->fresh()->remember_token);
        $this->assertNull($student->fresh()->remember_token);
        $this->assertNotNull($oldPresident->fresh()->date_fin_mandat);

        // Historiques 100% préservés
        $this->assertSame($oldPresident->id, $evenement->fresh()->utilisateur_id);
        $this->assertSame($oldPresident->id, $annonce->fresh()->utilisateur_id);
        $this->assertSame($student->id, $inscription->fresh()->utilisateur_id);

        // GET /api/admin/president-initial retourne bien la NOUVELLE présidente actuelle (pas l'ancienne)
        $this->getJson('/api/admin/president-initial')
            ->assertOk()
            ->assertJsonPath('initialized', true)
            ->assertJsonPath('president.id', $student->id)
            ->assertJsonPath('president.compte_actif', true);

        // Impossible de réactiver l'ancien président (mandat terminé -> 409 MANDATE_ENDED)
        $this->postJson("/api/admin/acces/{$oldPresident->id}/reactiver")
            ->assertStatus(409)
            ->assertJsonPath('code', 'MANDATE_ENDED');

        // Même si le nouveau président est temporairement désactivé, l'ancien président terminé reste non réactivable
        $this->postJson("/api/admin/acces/{$student->id}/desactiver")->assertOk();
        $this->postJson("/api/admin/acces/{$oldPresident->id}/reactiver")
            ->assertStatus(409)
            ->assertJsonPath('code', 'MANDATE_ENDED');

        // En revanche, le nouveau président (désactivation temporaire) peut être réactivé normalement
        $this->postJson("/api/admin/acces/{$student->id}/reactiver")->assertOk();

        // Session active et login de l'ancien président immédiatement bloqués
        Sanctum::actingAs($oldPresident);
        $this->getJson('/api/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_DISABLED');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => $oldPresident->email,
                'password' => 'AgoraLyon2026',
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_DISABLED');

        // Connexion refusée avec l'ancienne adresse personnelle de la nouvelle présidente
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'manon@univ-lyon2.fr',
                'password' => 'AgoraLyon2026',
            ])
            ->assertUnauthorized();

        // Connexion réussie du nouveau président avec president@uiz.ma et distinction dans l'annuaire /api/membres
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'president@uiz.ma',
                'password' => 'AgoraLyon2026',
            ])
            ->assertOk()
            ->assertJsonPath('user.role', 'PRESIDENT')
            ->assertJsonPath('user.email', 'president@uiz.ma')
            ->assertJsonPath('user.email_personnel', 'manon@univ-lyon2.fr');

        $membersResponse = $this->withHeaders($this->spaHeaders())->getJson('/api/membres');
        $membersResponse->assertOk()
            ->assertJsonPath('counts.active', 3) // nouveau président + secrétaire + trésorier
            ->assertJsonPath('counts.inactive_board', 1) // ancien président
            ->assertJsonPath('counts.total', 4);

        $formerInDirectory = collect($membersResponse->json('membres'))
            ->firstWhere('id', $oldPresident->id);
        $this->assertNotNull($formerInDirectory);
        $this->assertTrue($formerInDirectory['est_ancien_president']);
        $this->assertFalse($formerInDirectory['compte_actif']);
    }
}
