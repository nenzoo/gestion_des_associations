<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\TypeOperation;
use App\Models\Annonce;
use App\Models\OperationFinanciere;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BureauRoleManagementTest extends TestCase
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

    public function test_only_president_can_access_bureau_management_endpoints(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510240');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', '22510851');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', '22610482');

        $payload = [
            'role' => 'SECRETAIRE',
            'utilisateur_id' => $etudiant->id,
        ];

        $this->getJson('/api/bureau')->assertUnauthorized();
        $this->postJson('/api/bureau/nommer', $payload)->assertUnauthorized();

        foreach ([$admin, $secretaire, $tresorier, $etudiant] as $forbiddenUser) {
            Sanctum::actingAs($forbiddenUser);
            $this->getJson('/api/bureau')
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->postJson('/api/bureau/nommer', $payload)
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        }

        Sanctum::actingAs($president);
        $this->getJson('/api/bureau')
            ->assertOk()
            ->assertJsonPath('secretaire.id', $secretaire->id)
            ->assertJsonPath('tresorier.id', $tresorier->id)
            ->assertJsonCount(1, 'candidats')
            ->assertJsonPath('candidats.0.id', $etudiant->id);
    }

    public function test_president_can_appoint_and_replace_secretary_and_treasurer_preserving_history_and_refreshing_permissions(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $studentA = $this->createUser(Role::ETUDIANT, 'student.a@univ-lyon2.fr', '22610011');
        $studentB = $this->createUser(Role::ETUDIANT, 'student.b@univ-lyon2.fr', '22610012');
        $studentC = $this->createUser(Role::ETUDIANT, 'student.c@univ-lyon2.fr', '22610013');
        $studentD = $this->createUser(Role::ETUDIANT, 'student.d@univ-lyon2.fr', '22610014');

        $initialCount = Utilisateur::count();

        Sanctum::actingAs($president);

        // 1. Nomination initiale du Secrétaire (poste vacant)
        $this->postJson('/api/bureau/nommer', [
            'role' => 'SECRETAIRE',
            'utilisateur_id' => $studentA->id,
        ])->assertOk()
            ->assertJsonPath('ancien_titulaire', null)
            ->assertJsonPath('nouveau_titulaire.id', $studentA->id)
            ->assertJsonPath('nouveau_titulaire.role', 'SECRETAIRE');

        // 2. Nomination initiale du Trésorier (poste vacant)
        $this->postJson('/api/bureau/nommer', [
            'role' => 'TRESORIER',
            'utilisateur_id' => $studentB->id,
        ])->assertOk()
            ->assertJsonPath('ancien_titulaire', null)
            ->assertJsonPath('nouveau_titulaire.id', $studentB->id)
            ->assertJsonPath('nouveau_titulaire.role', 'TRESORIER');

        // Historiques créés par Secrétaire A et Trésorier B
        $annonce = Annonce::create([
            'titre' => 'Annonce Secrétaire A',
            'categorie' => 'Campus',
            'contenu' => 'Annonce rédigée par le premier secrétaire.',
            'date_publication' => now(),
            'utilisateur_id' => $studentA->id,
        ]);

        $operation = OperationFinanciere::create([
            'description' => 'Recette Trésorier B',
            'categorie' => 'Subventions',
            'montant' => '150.00',
            'date_operation' => '2026-11-10',
            'type_operation' => TypeOperation::RECETTE,
            'utilisateur_id' => $studentB->id,
        ]);

        $studentA->forceFill(['remember_token' => 'sec-a-remember'])->save();
        $studentB->forceFill(['remember_token' => 'tres-b-remember'])->save();

        // 3. Remplacement du Secrétaire A par C
        $this->postJson('/api/bureau/nommer', [
            'role' => 'SECRETAIRE',
            'utilisateur_id' => $studentC->id,
        ])->assertOk()
            ->assertJsonPath('ancien_titulaire.id', $studentA->id)
            ->assertJsonPath('ancien_titulaire.role', 'ETUDIANT')
            ->assertJsonPath('ancien_titulaire.statut_adhesion', 'ACTIVE')
            ->assertJsonPath('ancien_titulaire.compte_actif', true)
            ->assertJsonPath('nouveau_titulaire.id', $studentC->id)
            ->assertJsonPath('nouveau_titulaire.role', 'SECRETAIRE');

        // 4. Remplacement du Trésorier B par D
        $this->postJson('/api/bureau/nommer', [
            'role' => 'TRESORIER',
            'utilisateur_id' => $studentD->id,
        ])->assertOk()
            ->assertJsonPath('ancien_titulaire.id', $studentB->id)
            ->assertJsonPath('ancien_titulaire.role', 'ETUDIANT')
            ->assertJsonPath('ancien_titulaire.statut_adhesion', 'ACTIVE')
            ->assertJsonPath('ancien_titulaire.compte_actif', true)
            ->assertJsonPath('nouveau_titulaire.id', $studentD->id)
            ->assertJsonPath('nouveau_titulaire.role', 'TRESORIER');

        // Unicité stricte, aucun compte créé ni supprimé, remember_token purgés, historiques intacts
        $this->assertSame($initialCount, Utilisateur::count());
        $this->assertSame(1, Utilisateur::where('role', Role::SECRETAIRE)->count());
        $this->assertSame(1, Utilisateur::where('role', Role::TRESORIER)->count());
        $this->assertNull($studentA->fresh()->remember_token);
        $this->assertNull($studentB->fresh()->remember_token);
        $this->assertSame($studentA->id, $annonce->fresh()->utilisateur_id);
        $this->assertSame($studentB->id, $operation->fresh()->utilisateur_id);

        // Permissions immédiatement actualisées :
        // Ancien secrétaire A ne peut plus accéder aux routes Secrétaire, mais accède à /api/mes-inscriptions
        Sanctum::actingAs($studentA->fresh());
        $this->getJson('/api/membres')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->getJson('/api/mes-inscriptions')->assertOk();

        // Ancien trésorier B ne peut plus accéder à la trésorerie, mais accède à /api/mes-inscriptions
        Sanctum::actingAs($studentB->fresh());
        $this->getJson('/api/operations-financieres')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->getJson('/api/mes-inscriptions')->assertOk();

        // Nouveau secrétaire C accède à /api/membres ; nouveau trésorier D accède à /api/operations-financieres
        Sanctum::actingAs($studentC->fresh());
        $this->getJson('/api/membres')->assertOk();

        Sanctum::actingAs($studentD->fresh());
        $this->getJson('/api/operations-financieres')->assertOk();
    }

    public function test_president_cannot_assign_self_invalid_roles_or_ineligible_candidates(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510240');
        $revoked = $this->createUser(Role::ETUDIANT, 'revoked@univ-lyon2.fr', '22610021', StatutAdhesion::REVOQUEE);
        $disabled = $this->createUser(Role::ETUDIANT, 'disabled@univ-lyon2.fr', '22610022', StatutAdhesion::ACTIVE, false);
        $pending = $this->createUser(Role::ETUDIANT, 'pending@univ-lyon2.fr', '22610023');
        Password::broker()->createToken($pending);

        Sanctum::actingAs($president);

        // Auto-nomination interdite
        $this->postJson('/api/bureau/nommer', [
            'role' => 'SECRETAIRE',
            'utilisateur_id' => $president->id,
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'CANNOT_ASSIGN_SELF');

        // Rôles interdits (PRESIDENT / ADMINISTRATEUR / ETUDIANT)
        foreach (['PRESIDENT', 'ADMINISTRATEUR', 'ETUDIANT'] as $badRole) {
            $this->postJson('/api/bureau/nommer', [
                'role' => $badRole,
                'utilisateur_id' => $revoked->id,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['role']);
        }

        // Candidat déjà Secrétaire ne peut pas être nommé Trésorier sans être ETUDIANT
        $this->postJson('/api/bureau/nommer', [
            'role' => 'TRESORIER',
            'utilisateur_id' => $secretaire->id,
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'CANDIDATE_NOT_STUDENT');

        // Administrateur interdit
        $this->postJson('/api/bureau/nommer', [
            'role' => 'TRESORIER',
            'utilisateur_id' => $admin->id,
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'CANDIDATE_NOT_STUDENT');

        // Étudiant révoqué / désactivé / non activé
        $this->postJson('/api/bureau/nommer', [
            'role' => 'TRESORIER',
            'utilisateur_id' => $revoked->id,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'CANDIDATE_MEMBERSHIP_NOT_ACTIVE');

        $this->postJson('/api/bureau/nommer', [
            'role' => 'TRESORIER',
            'utilisateur_id' => $disabled->id,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'CANDIDATE_ACCOUNT_DISABLED');

        $this->postJson('/api/bureau/nommer', [
            'role' => 'TRESORIER',
            'utilisateur_id' => $pending->id,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'CANDIDATE_PENDING_ACTIVATION');
    }
}
