<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\TypeOperation;
use App\Models\OperationFinanciere;
use App\Models\Utilisateur;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TresorerieApiTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(
        Role $role,
        string $email,
        ?string $numero = null,
        ?StatutAdhesion $statut = StatutAdhesion::ACTIVE,
    ): Utilisateur {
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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_treasurer_crud_updates_kpis_exactly_and_keeps_author_immutable(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 5, 10, 0, 0, 'Africa/Casablanca'));

        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', '22520101');
        $autre = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22520102');

        Sanctum::actingAs($tresorier);

        // 1. Précision décimale : 0.10 + 0.20 = 0.30 (sans erreur float)
        $r1 = $this->postJson('/api/operations-financieres', [
            'type_operation' => 'RECETTE',
            'description' => 'Vente café 1',
            'categorie' => 'Billetterie',
            'montant' => '0.10',
            'date_operation' => '2026-10-05',
            'note' => 'Stand du matin',
            'justificatif' => 'recu-cafe-1.pdf',
            'utilisateur_id' => $autre->id,
        ]);

        $r1->assertCreated()
            ->assertJsonPath('operation.montant', '0.10')
            ->assertJsonPath('operation.montant_centimes', 10)
            ->assertJsonPath('operation.utilisateur_id', $tresorier->id)
            ->assertJsonPath('synthese.total_recettes', '0.10')
            ->assertJsonPath('synthese.total_depenses', '0.00')
            ->assertJsonPath('synthese.solde', '0.10');

        $op1Id = $r1->json('operation.id');

        $r2 = $this->postJson('/api/operations-financieres', [
            'type_operation' => 'RECETTE',
            'description' => 'Vente café 2',
            'categorie' => 'Billetterie',
            'montant' => '0,20',
            'date_operation' => '2026-10-05',
        ]);

        $r2->assertCreated()
            ->assertJsonPath('operation.montant', '0.20')
            ->assertJsonPath('synthese.total_recettes', '0.30')
            ->assertJsonPath('synthese.total_depenses', '0.00')
            ->assertJsonPath('synthese.solde', '0.30');

        // 2. Soustraction exacte : 0.30 - 0.15 = 0.15
        $r3 = $this->postJson('/api/operations-financieres', [
            'type_operation' => 'DEPENSE',
            'description' => 'Gobelets recyclables',
            'categorie' => 'Fonctionnement',
            'montant' => '0.15',
            'date_operation' => '2026-10-05',
            'justificatif' => 'facture-gobelets.pdf',
        ]);

        $r3->assertCreated()
            ->assertJsonPath('synthese.total_recettes', '0.30')
            ->assertJsonPath('synthese.total_depenses', '0.15')
            ->assertJsonPath('synthese.solde', '0.15')
            ->assertJsonPath('synthese.recettes_count', 2)
            ->assertJsonPath('synthese.depenses_count', 1);

        $op3Id = $r3->json('operation.id');

        // 3. Modification avec inversion RECETTE -> DEPENSE et tentative de changer utilisateur_id
        $update = $this->putJson("/api/operations-financieres/{$op1Id}", [
            'type_operation' => 'DEPENSE',
            'description' => 'Remboursement café 1',
            'categorie' => 'Fonctionnement',
            'montant' => '0.10',
            'date_operation' => '2026-10-05',
            'utilisateur_id' => $autre->id,
        ]);

        // Maintenant : recettes = 0.20, dépenses = 0.15 + 0.10 = 0.25 => solde négatif -0.05
        $update->assertOk()
            ->assertJsonPath('operation.type_operation', 'DEPENSE')
            ->assertJsonPath('operation.utilisateur_id', $tresorier->id)
            ->assertJsonPath('synthese.total_recettes', '0.20')
            ->assertJsonPath('synthese.total_depenses', '0.25')
            ->assertJsonPath('synthese.solde', '-0.05');

        $this->assertSame($tresorier->id, OperationFinanciere::findOrFail($op1Id)->utilisateur_id);

        // 4. Suppression d'une dépense de 0.15 => recettes 0.20, dépenses 0.10 => solde 0.10
        $this->deleteJson("/api/operations-financieres/{$op3Id}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $op3Id)
            ->assertJsonPath('synthese.total_recettes', '0.20')
            ->assertJsonPath('synthese.total_depenses', '0.10')
            ->assertJsonPath('synthese.solde', '0.10');

        $this->assertDatabaseMissing('operations_financieres', ['id' => $op3Id]);
    }

    public function test_negative_balance_monthly_aggregates_and_global_summary_under_filters(): void
    {
        $tresorier = $this->createUser(Role::TRESORIER, 'adam-neg@univ-lyon2.fr', '22520105');
        Sanctum::actingAs($tresorier);

        Carbon::setTestNow(Carbon::create(2026, 9, 15, 11, 0, 0, 'Africa/Casablanca'));
        $this->postJson('/api/operations-financieres', [
            'type_operation' => 'RECETTE',
            'description' => 'Subvention rentrée',
            'categorie' => 'Subventions',
            'montant' => '100.00',
            'date_operation' => '2026-09-15',
        ])->assertCreated();

        Carbon::setTestNow(Carbon::create(2026, 10, 20, 14, 0, 0, 'Africa/Casablanca'));
        $this->postJson('/api/operations-financieres', [
            'type_operation' => 'DEPENSE',
            'description' => 'Sonorisation gala',
            'categorie' => 'Événements',
            'montant' => '250.75',
            'date_operation' => '2026-10-20',
        ])->assertCreated();

        // Filtre par type=RECETTE : seules les recettes sont retournées, MAIS la synthèse reste GLOBALE !
        $filtered = $this->getJson('/api/operations-financieres?type=RECETTE&period=2026-09');
        $filtered->assertOk()
            ->assertJsonCount(1, 'operations')
            ->assertJsonPath('filtered_count', 1)
            ->assertJsonPath('synthese.total_recettes', '100.00')
            ->assertJsonPath('synthese.total_depenses', '250.75')
            ->assertJsonPath('synthese.solde', '-150.75')
            ->assertJsonPath('mensuel.0.mois', '2026-09')
            ->assertJsonPath('mensuel.0.recettes', '100.00')
            ->assertJsonPath('mensuel.0.depenses', '0.00')
            ->assertJsonPath('mensuel.1.mois', '2026-10')
            ->assertJsonPath('mensuel.1.recettes', '0.00')
            ->assertJsonPath('mensuel.1.depenses', '250.75')
            ->assertJsonPath('periodes.0.value', '2026-10')
            ->assertJsonPath('periodes.1.value', '2026-09');
    }

    public function test_president_has_strict_read_only_access_and_other_roles_are_forbidden(): void
    {
        $tresorier = $this->createUser(Role::TRESORIER, 'adam-acl@univ-lyon2.fr', '22520110');
        $president = $this->createUser(Role::PRESIDENT, 'emma-acl@univ-lyon2.fr', '22520111');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'clara-acl@univ-lyon2.fr', '22520112');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon-acl@univ-lyon2.fr', '22520113');
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin-acl@univ-lyon2.fr', null);
        $revokedTresorier = $this->createUser(
            Role::TRESORIER,
            'revoked-tres@univ-lyon2.fr',
            '22520114',
            StatutAdhesion::REVOQUEE,
        );

        $operation = OperationFinanciere::create([
            'type_operation' => TypeOperation::RECETTE,
            'description' => 'Cotisations rentrée',
            'categorie' => 'Adhésions',
            'montant' => '500.00',
            'date_operation' => '2026-09-10',
            'utilisateur_id' => $tresorier->id,
        ]);

        $payload = [
            'type_operation' => 'DEPENSE',
            'description' => 'Achat fournitures',
            'categorie' => 'Fonctionnement',
            'montant' => '45.00',
            'date_operation' => '2026-10-01',
        ];

        // Visiteur non connecté -> 401
        $this->getJson('/api/operations-financieres')->assertUnauthorized();
        $this->getJson("/api/operations-financieres/{$operation->id}")->assertUnauthorized();
        $this->postJson('/api/operations-financieres', $payload)->assertUnauthorized();

        // PRESIDENT : lecture OK, écriture strictement interdite (403 FORBIDDEN_ROLE)
        Sanctum::actingAs($president);
        $this->getJson('/api/operations-financieres')
            ->assertOk()
            ->assertJsonPath('synthese.solde', '500.00');
        $this->getJson("/api/operations-financieres/{$operation->id}")
            ->assertOk()
            ->assertJsonPath('operation.montant', '500.00');
        $this->postJson('/api/operations-financieres', $payload)
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->putJson("/api/operations-financieres/{$operation->id}", $payload)
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        $this->deleteJson("/api/operations-financieres/{$operation->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN_ROLE');

        // SECRETAIRE, ETUDIANT, ADMINISTRATEUR : lecture ET écriture strictement interdites
        foreach ([$secretaire, $etudiant, $admin] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/operations-financieres')
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->getJson("/api/operations-financieres/{$operation->id}")
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->postJson('/api/operations-financieres', $payload)
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->putJson("/api/operations-financieres/{$operation->id}", $payload)
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->deleteJson("/api/operations-financieres/{$operation->id}")
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        }

        // Trésorier révoqué -> 403 MEMBERSHIP_REVOKED (et session invalidée)
        Sanctum::actingAs($revokedTresorier);
        $this->getJson('/api/operations-financieres')
            ->assertForbidden()
            ->assertJsonPath('code', 'MEMBERSHIP_REVOKED');

        Sanctum::actingAs($revokedTresorier);
        $this->postJson('/api/operations-financieres', $payload)
            ->assertForbidden()
            ->assertJsonPath('code', 'MEMBERSHIP_REVOKED');
    }

    public function test_validation_rejects_invalid_amounts_sql_overflow_and_invalid_receipts(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 15, 12, 0, 0, 'Africa/Casablanca'));

        $tresorier = $this->createUser(Role::TRESORIER, 'adam-val@univ-lyon2.fr', '22520120');
        Sanctum::actingAs($tresorier);

        $base = [
            'type_operation' => 'DEPENSE',
            'description' => 'Test validation montant',
            'categorie' => 'Fonctionnement',
            'date_operation' => '2026-10-15',
        ];

        // Montants invalides : négatif, nul, 3 décimales, dépassement DECIMAL(10,2), non numérique
        foreach (['-10.00', '0', '0.00', '12.345', '100000000.00', 'abc'] as $badAmount) {
            $this->postJson('/api/operations-financieres', array_merge($base, [
                'montant' => $badAmount,
            ]))->assertUnprocessable()
                ->assertJsonValidationErrors(['montant']);
        }

        // Justificatifs invalides
        foreach (['facture.jpg', '../secret.pdf', 'dossier/facture.pdf', '.pdf'] as $badReceipt) {
            $this->postJson('/api/operations-financieres', array_merge($base, [
                'montant' => '25.00',
                'justificatif' => $badReceipt,
            ]))->assertUnprocessable()
                ->assertJsonValidationErrors(['justificatif']);
        }

        // Catégorie et type invalides
        $this->postJson('/api/operations-financieres', [
            'type_operation' => 'VIREMENT',
            'description' => 'Opération invalide',
            'categorie' => 'Catégorie Inconnue',
            'montant' => '25.00',
            'date_operation' => '15/10/2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['type_operation', 'categorie', 'date_operation']);

        // Borne maximale SQL DECIMAL(10,2) acceptée avec précision exacte
        $this->postJson('/api/operations-financieres', array_merge($base, [
            'type_operation' => 'RECETTE',
            'montant' => '99999999.99',
        ]))->assertCreated()
            ->assertJsonPath('operation.montant', '99999999.99')
            ->assertJsonPath('synthese.total_recettes', '99999999.99');
    }
}
