<?php

namespace Tests\Feature;

use App\Enums\ActionAuditTresorerie;
use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Models\OperationFinanciere;
use App\Models\OperationFinanciereAudit;
use App\Models\Utilisateur;
use App\Services\TresorerieService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TresorerieDailyLockAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createUser(
        Role $role,
        string $email,
        ?string $personalEmail = null,
        ?string $numero = null,
    ): Utilisateur {
        return Utilisateur::create([
            'nom' => 'Nom'.$role->value,
            'prenom' => 'Prenom',
            'email' => $email,
            'email_personnel' => $personalEmail,
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => $numero,
            'role' => $role,
            'statut_adhesion' => $role === Role::ADMINISTRATEUR ? null : StatutAdhesion::ACTIVE,
            'compte_actif' => true,
        ]);
    }

    public function test_same_day_operations_are_editable_and_deletable_with_complete_audit_trail_until_23_59_59_casablanca(): void
    {
        $tresorier = $this->createUser(Role::TRESORIER, 'tresorier@uiz.ma', 'adam.secret@uiz.local', '22520201');
        Sanctum::actingAs($tresorier);

        // Enregistrement le 13 décembre 2026 à 09:30 heure locale Maroc
        Carbon::setTestNow(Carbon::create(2026, 12, 13, 9, 30, 0, 'Africa/Casablanca'));

        $recetteResp = $this->postJson('/api/operations-financieres', [
            'type_operation' => 'RECETTE',
            'description' => 'Cotisations journée',
            'categorie' => 'Adhésions',
            'montant' => '500.00',
            'date_operation' => '2026-12-13',
        ])->assertCreated()
            ->assertJsonPath('operation.est_verrouillee', false)
            ->assertJsonPath('operation.est_modifiable', true)
            ->assertJsonPath('operation.date_enregistrement', '2026-12-13');

        $recetteId = (int) $recetteResp->json('operation.id');

        $depenseResp = $this->postJson('/api/operations-financieres', [
            'type_operation' => 'DEPENSE',
            'description' => 'Impression affiches',
            'categorie' => 'Communication',
            'montant' => '120.00',
            'date_operation' => '2026-12-13',
        ])->assertCreated()
            ->assertJsonPath('operation.est_verrouillee', false);

        $depenseId = (int) $depenseResp->json('operation.id');

        // À 23:59:59 Africa/Casablanca, la journée comptable n'est pas encore close
        Carbon::setTestNow(Carbon::create(2026, 12, 13, 23, 59, 59, 'Africa/Casablanca'));

        $this->putJson("/api/operations-financieres/{$recetteId}", [
            'type_operation' => 'RECETTE',
            'description' => 'Cotisations journée ajustées',
            'categorie' => 'Adhésions',
            'montant' => '550.00',
            'date_operation' => '2026-12-13',
        ])->assertOk()
            ->assertJsonPath('operation.montant', '550.00')
            ->assertJsonPath('operation.est_verrouillee', false);

        // Suppression de la dépense dans la même journée -> doit laisser une trace d'audit persistante
        $this->deleteJson("/api/operations-financieres/{$depenseId}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $depenseId);

        $this->assertDatabaseMissing('operations_financieres', ['id' => $depenseId]);

        // Vérification complète du journal d'audit (CREATION x2, MODIFICATION x1, SUPPRESSION x1)
        $audits = OperationFinanciereAudit::query()->orderBy('id')->get();
        $this->assertCount(4, $audits);

        $this->assertSame(ActionAuditTresorerie::CREATION, $audits[0]->action);
        $this->assertSame($recetteId, $audits[0]->operation_financiere_id);
        $this->assertNull($audits[0]->anciennes_valeurs);
        $this->assertSame('500.00', $audits[0]->nouvelles_valeurs['montant']);

        $this->assertSame(ActionAuditTresorerie::CREATION, $audits[1]->action);
        $this->assertSame($depenseId, $audits[1]->operation_financiere_id);

        $this->assertSame(ActionAuditTresorerie::MODIFICATION, $audits[2]->action);
        $this->assertSame($recetteId, $audits[2]->operation_financiere_id);
        $this->assertSame('500.00', $audits[2]->anciennes_valeurs['montant']);
        $this->assertSame('550.00', $audits[2]->nouvelles_valeurs['montant']);

        $this->assertSame(ActionAuditTresorerie::SUPPRESSION, $audits[3]->action);
        $this->assertSame($depenseId, $audits[3]->operation_financiere_id);
        $this->assertSame('120.00', $audits[3]->anciennes_valeurs['montant']);
        $this->assertNull($audits[3]->nouvelles_valeurs);
    }

    public function test_operations_automatically_lock_at_casablanca_midnight_for_both_income_and_expense(): void
    {
        $tresorier = $this->createUser(Role::TRESORIER, 'tresorier@uiz.ma', 'adam.secret@uiz.local', '22520202');
        Sanctum::actingAs($tresorier);

        // 22:30 UTC = 23:30 Africa/Casablanca (Maroc UTC+1 en décembre)
        Carbon::setTestNow(Carbon::create(2026, 12, 13, 22, 30, 0, 'UTC'));

        $recetteId = (int) $this->postJson('/api/operations-financieres', [
            'type_operation' => 'RECETTE',
            'description' => 'Recette soir 500 DH',
            'categorie' => 'Billetterie',
            'montant' => '500.00',
            'date_operation' => '2026-12-13',
        ])->assertCreated()->json('operation.id');

        $depenseId = (int) $this->postJson('/api/operations-financieres', [
            'type_operation' => 'DEPENSE',
            'description' => 'Dépense soir 80 DH',
            'categorie' => 'Fonctionnement',
            'montant' => '80.00',
            'date_operation' => '2026-12-13',
        ])->assertCreated()->json('operation.id');

        // 23:00:00 UTC le 13 décembre = 00:00:00 le 14 décembre à Casablanca -> VERROUILLÉ AUTOMATIQUEMENT !
        Carbon::setTestNow(Carbon::create(2026, 12, 13, 23, 0, 0, 'UTC'));

        $overview = $this->getJson('/api/operations-financieres')
            ->assertOk()
            ->assertJsonPath('date_comptable_courante', '2026-12-14')
            ->assertJsonPath('fuseau_horaire', 'Africa/Casablanca');

        foreach ($overview->json('operations') as $op) {
            $this->assertTrue($op['est_verrouillee']);
            $this->assertFalse($op['est_modifiable']);
        }

        // Toute tentative de modification (y compris en tentant de déplacer la date vers 2026-12-14) est refusée (403)
        foreach ([$recetteId, $depenseId] as $lockedId) {
            $this->putJson("/api/operations-financieres/{$lockedId}", [
                'type_operation' => 'DEPENSE',
                'description' => 'Tentative altération',
                'categorie' => 'Fonctionnement',
                'montant' => '1.00',
                'date_operation' => '2026-12-14',
            ])->assertForbidden()
                ->assertJsonPath('code', 'OPERATION_LOCKED');

            $this->deleteJson("/api/operations-financieres/{$lockedId}")
                ->assertForbidden()
                ->assertJsonPath('code', 'OPERATION_LOCKED');
        }

        // Les écritures originales sont 100 % intactes en base (exact en centimes)
        $this->assertSame(50000, TresorerieService::extractOperationCents(OperationFinanciere::findOrFail($recetteId)));
        $this->assertSame(8000, TresorerieService::extractOperationCents(OperationFinanciere::findOrFail($depenseId)));
    }

    public function test_backdating_postdating_and_changing_operation_date_are_strictly_blocked(): void
    {
        $tresorier = $this->createUser(Role::TRESORIER, 'tresorier@uiz.ma', 'adam.secret@uiz.local', '22520203');
        Sanctum::actingAs($tresorier);

        Carbon::setTestNow(Carbon::create(2026, 12, 13, 14, 0, 0, 'Africa/Casablanca'));

        // Interdiction d'antidater une nouvelle opération
        $this->postJson('/api/operations-financieres', [
            'type_operation' => 'RECETTE',
            'description' => 'Tentative antidatage',
            'categorie' => 'Subventions',
            'montant' => '100.00',
            'date_operation' => '2026-12-12',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['date_operation']);

        // Interdiction de postdater une nouvelle opération
        $this->postJson('/api/operations-financieres', [
            'type_operation' => 'RECETTE',
            'description' => 'Tentative postdatage',
            'categorie' => 'Subventions',
            'montant' => '100.00',
            'date_operation' => '2026-12-14',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['date_operation']);

        // Création valide aujourd'hui, puis tentative de changer sa date vers demain ou hier
        $opId = (int) $this->postJson('/api/operations-financieres', [
            'type_operation' => 'RECETTE',
            'description' => 'Recette du jour',
            'categorie' => 'Subventions',
            'montant' => '100.00',
            'date_operation' => '2026-12-13',
        ])->assertCreated()->json('operation.id');

        foreach (['2026-12-12', '2026-12-14'] as $forgedDate) {
            $this->putJson("/api/operations-financieres/{$opId}", [
                'type_operation' => 'RECETTE',
                'description' => 'Recette date modifiée',
                'categorie' => 'Subventions',
                'montant' => '100.00',
                'date_operation' => $forgedDate,
            ])->assertUnprocessable()
                ->assertJsonPath('code', 'OPERATION_DATE_IMMUTABLE');
        }

        $this->assertSame('2026-12-13', OperationFinanciere::findOrFail($opId)->date_operation?->format('Y-m-d'));
    }

    public function test_regularization_workflow_for_locked_operation_and_audit_access_controls(): void
    {
        $tresorier = $this->createUser(Role::TRESORIER, 'tresorier@uiz.ma', 'adam.secret@uiz.local', '22520204');
        $president = $this->createUser(Role::PRESIDENT, 'president@uiz.ma', 'emma.secret@uiz.local', '22520205');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'secretaire@uiz.ma', 'lea.secret@uiz.local', '22520206');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon@uiz.local', null, '22520207');
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@uiz.ma', 'admin.secret@uiz.local');

        // Jour 1 : création d'une recette de 500 DH par erreur (montant réel = 450 DH)
        Carbon::setTestNow(Carbon::create(2026, 12, 13, 15, 0, 0, 'Africa/Casablanca'));
        Sanctum::actingAs($tresorier);

        $originId = (int) $this->postJson('/api/operations-financieres', [
            'type_operation' => 'RECETTE',
            'description' => 'Recette événement tech',
            'categorie' => 'Billetterie',
            'montant' => '500.00',
            'date_operation' => '2026-12-13',
        ])->assertCreated()->json('operation.id');

        // Impossible de régulariser une opération encore dans sa journée courante (409 OPERATION_NOT_LOCKED)
        $this->postJson("/api/operations-financieres/{$originId}/regulariser", [
            'type_operation' => 'DEPENSE',
            'description' => 'Régularisation trop tôt',
            'categorie' => 'Billetterie',
            'montant' => '50.00',
            'motif_regularisation' => 'Erreur de saisie détectée le jour même.',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'OPERATION_NOT_LOCKED');

        // Jour 2 : l'opération est verrouillée -> régularisation obligatoire avec motif
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 0, 0, 'Africa/Casablanca'));

        // Motif manquant -> 422
        $this->postJson("/api/operations-financieres/{$originId}/regulariser", [
            'type_operation' => 'DEPENSE',
            'description' => 'Correction billetterie',
            'categorie' => 'Billetterie',
            'montant' => '50.00',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['motif_regularisation']);

        // Régularisation valide : dépense corrective de 50.00 DH -> solde net 450.00 DH
        $regResp = $this->postJson("/api/operations-financieres/{$originId}/regulariser", [
            'type_operation' => 'DEPENSE',
            'description' => 'Régularisation billetterie tech',
            'categorie' => 'Billetterie',
            'montant' => '50.00',
            'motif_regularisation' => 'Correction d’un écart de caisse de 50 DH constaté après clôture.',
            'justificatif' => 'pv-regularisation-2026.pdf',
        ])->assertCreated()
            ->assertJsonPath('operation.est_regularisation', true)
            ->assertJsonPath('operation.operation_origine_id', $originId)
            ->assertJsonPath('operation.motif_regularisation', 'Correction d’un écart de caisse de 50 DH constaté après clôture.')
            ->assertJsonPath('operation.date_operation', '2026-12-14')
            ->assertJsonPath('operation.est_verrouillee', false)
            ->assertJsonPath('synthese.total_recettes', '500.00')
            ->assertJsonPath('synthese.total_depenses', '50.00')
            ->assertJsonPath('synthese.solde', '450.00');

        $regId = (int) $regResp->json('operation.id');

        // L'opération originale est conservée 100 % intacte et compte 1 régularisation liée
        $originFresh = OperationFinanciere::withCount('regularisations')->findOrFail($originId);
        $this->assertSame(50000, TresorerieService::extractOperationCents($originFresh));
        $this->assertFalse($originFresh->est_regularisation);
        $this->assertSame(1, $originFresh->regularisations_count);

        // Journal d'audit : accessible au TRESORIER et à la PRESIDENT (lecture seule), sans exposer d'email personnel
        foreach ([$tresorier, $president] as $reader) {
            Sanctum::actingAs($reader);
            $auditResp = $this->getJson('/api/operations-financieres/audit')
                ->assertOk()
                ->assertJsonPath('count', 2)
                ->assertJsonPath('audits.0.action', 'REGULARISATION')
                ->assertJsonPath('audits.0.operation_financiere_id', $regId)
                ->assertJsonPath('audits.0.anciennes_valeurs.operation_origine_id', $originId);

            $raw = (string) $auditResp->getContent();
            $this->assertStringNotContainsString('adam.secret@uiz.local', $raw);
            $this->assertStringNotContainsString('emma.secret@uiz.local', $raw);
        }

        // La Présidente ne peut pas créer de régularisation (403 FORBIDDEN_ROLE)
        Sanctum::actingAs($president);
        $this->postJson("/api/operations-financieres/{$originId}/regulariser", [
            'type_operation' => 'DEPENSE',
            'description' => 'Tentative présidente',
            'categorie' => 'Billetterie',
            'montant' => '10.00',
            'motif_regularisation' => 'Tentative non autorisée.',
        ])->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN_ROLE');

        // Les autres rôles ne peuvent accéder ni à l'audit ni à la régularisation
        foreach ([$secretaire, $etudiant, $admin] as $forbidden) {
            Sanctum::actingAs($forbidden);
            $this->getJson('/api/operations-financieres/audit')
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->postJson("/api/operations-financieres/{$originId}/regulariser", [
                'type_operation' => 'DEPENSE',
                'description' => 'Tentative interdite',
                'categorie' => 'Billetterie',
                'montant' => '10.00',
                'motif_regularisation' => 'Tentative non autorisée.',
            ])->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        }
    }
}
