<?php

namespace Tests\Feature\Evenement;

use App\Enums\ActionAuditTresorerie;
use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Enums\TypeOperation;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\OperationFinanciere;
use App\Models\OperationFinanciereAudit;
use App\Models\Utilisateur;
use App\Services\TresorerieService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class PaidEventPaymentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(Role $role, string $email, ?string $numero = null): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'Nom'.$role->value,
            'prenom' => 'Prenom',
            'email' => $email,
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => $numero,
            'role' => $role,
            'statut_adhesion' => $role === Role::ADMINISTRATEUR ? null : StatutAdhesion::ACTIVE,
            'compte_actif' => true,
        ]);
    }

    private function createEvent(
        Utilisateur $author,
        string $tarif = '50.00',
        int $capacite = 10,
        ?Carbon $date = null,
    ): Evenement {
        return Evenement::create([
            'titre' => $tarif === '0.00' ? 'Atelier gratuit' : 'Gala ELITE Payant',
            'description' => 'Description test.',
            'date_evenement' => $date ?? now()->addDays(5),
            'lieu' => 'Campus Agadir',
            'categorie' => 'Soirée',
            'capacite_max' => $capacite,
            'tarif' => $tarif,
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $author->id,
        ]);
    }

    public function test_free_event_confirms_immediately_and_enforces_capacity(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'president@uiz.ma', '22500001');
        $e1 = $this->createUser(Role::ETUDIANT, 'e1@etu.uiz.ma', '22600001');
        $e2 = $this->createUser(Role::ETUDIANT, 'e2@etu.uiz.ma', '22600002');
        $event = $this->createEvent($president, '0.00', 1);

        Sanctum::actingAs($e1);
        $this->postJson("/api/evenements/{$event->id}/inscription")
            ->assertCreated()
            ->assertJsonPath('requires_payment', false)
            ->assertJsonPath('inscription.statut', StatutInscription::ACTIVE->value)
            ->assertJsonPath('inscription.est_confirmee', true)
            ->assertJsonPath('evenement.inscrits_count', 1)
            ->assertJsonPath('evenement.places_restantes', 0);

        $this->assertSame(0, OperationFinanciere::count());

        Sanctum::actingAs($e2);
        $this->postJson("/api/evenements/{$event->id}/inscription")
            ->assertStatus(409)
            ->assertJsonPath('code', 'EVENT_FULL');
    }

    public function test_paid_event_creates_pending_payment_hold_and_reserves_seat_for_24h(): void
    {
        $baseNow = Carbon::parse('2027-05-01 10:00:00');
        Carbon::setTestNow($baseNow);

        try {
            $president = $this->createUser(Role::PRESIDENT, 'president@uiz.ma', '22500001');
            $e1 = $this->createUser(Role::ETUDIANT, 'e1@etu.uiz.ma', '22600001');
            $e2 = $this->createUser(Role::ETUDIANT, 'e2@etu.uiz.ma', '22600002');
            $event = $this->createEvent($president, '75.50', 1, $baseNow->copy()->addDays(10));

            // Étudiant 1 demande une inscription (tente même d'envoyer un faux tarif -> ignoré)
            Sanctum::actingAs($e1);
            $res = $this->postJson("/api/evenements/{$event->id}/inscription", [
                'montant_tarif' => '0.00',
                'statut' => 'CONFIRME',
            ]);

            $res->assertCreated()
                ->assertJsonPath('requires_payment', true)
                ->assertJsonPath('inscription.statut', StatutInscription::EN_ATTENTE_PAIEMENT->value)
                ->assertJsonPath('inscription.est_confirmee', false)
                ->assertJsonPath('inscription.est_en_attente_paiement', true)
                ->assertJsonPath('inscription.montant_tarif', '75.50')
                ->assertJsonPath('inscription.montant_tarif_centimes', 7550)
                ->assertJsonPath('evenement.inscrits_count', 0)
                ->assertJsonPath('evenement.en_attente_paiement_count', 1)
                ->assertJsonPath('evenement.places_occupees_count', 1)
                ->assertJsonPath('evenement.places_restantes', 0)
                ->assertJsonPath('evenement.est_inscrit', false)
                ->assertJsonPath('evenement.est_en_attente_paiement', true);

            $expiresAt = Carbon::parse($res->json('inscription.date_expiration_paiement'));
            $this->assertTrue($expiresAt->equalTo($baseNow->copy()->addHours(24)));

            // Double demande par le même étudiant -> 409 PAYMENT_ALREADY_PENDING
            $this->postJson("/api/evenements/{$event->id}/inscription")
                ->assertStatus(409)
                ->assertJsonPath('code', 'PAYMENT_ALREADY_PENDING');

            // Étudiant 2 bloqué car la place est temporairement réservée -> 409 EVENT_FULL
            Sanctum::actingAs($e2);
            $this->postJson("/api/evenements/{$event->id}/inscription")
                ->assertStatus(409)
                ->assertJsonPath('code', 'EVENT_FULL');

            // Espace étudiant 1 : confirmed_count = 0, pending_count = 1
            Sanctum::actingAs($e1);
            $this->getJson('/api/mes-inscriptions')
                ->assertOk()
                ->assertJsonPath('confirmed_count', 0)
                ->assertJsonPath('pending_count', 1)
                ->assertJsonPath('inscriptions.0.statut', StatutInscription::EN_ATTENTE_PAIEMENT->value);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_only_treasurer_can_confirm_payment_and_creates_single_linked_receipt(): void
    {
        $baseNow = Carbon::parse('2027-05-02 14:00:00');
        Carbon::setTestNow($baseNow);

        try {
            $president = $this->createUser(Role::PRESIDENT, 'president@uiz.ma', '22500001');
            $secretaire = $this->createUser(Role::SECRETAIRE, 'secretaire@uiz.ma', '22500002');
            $tresorier = $this->createUser(Role::TRESORIER, 'tresorier@uiz.ma', '22500003');
            $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@uiz.ma', null);
            $etudiant = $this->createUser(Role::ETUDIANT, 'manon@etu.uiz.ma', '22600001');

            $event = $this->createEvent($president, '120.25', 20, $baseNow->copy()->addDays(7));

            Sanctum::actingAs($etudiant);
            $regRes = $this->postJson("/api/evenements/{$event->id}/inscription")->assertCreated();
            $inscriptionId = $regRes->json('inscription.id');

            // Refus pour Président, Secrétaire, Étudiant et Administrateur
            foreach ([$president, $secretaire, $etudiant, $admin] as $unauthorized) {
                Sanctum::actingAs($unauthorized);
                $this->postJson("/api/inscriptions/{$inscriptionId}/confirmer-paiement")
                    ->assertForbidden();
                $this->getJson('/api/tresorerie/paiements-inscriptions')
                    ->assertForbidden();
            }

            // Consultation par le Trésorier
            Sanctum::actingAs($tresorier);
            $this->getJson('/api/tresorerie/paiements-inscriptions?statut=EN_ATTENTE_PAIEMENT')
                ->assertOk()
                ->assertJsonPath('counts.pending', 1)
                ->assertJsonPath('inscriptions.0.id', $inscriptionId)
                ->assertJsonPath('inscriptions.0.montant_tarif', '120.25');

            // Confirmation par le Trésorier
            $confirmRes = $this->postJson("/api/inscriptions/{$inscriptionId}/confirmer-paiement");
            $confirmRes->assertOk()
                ->assertJsonPath('inscription.statut', StatutInscription::CONFIRME->value)
                ->assertJsonPath('inscription.est_confirmee', true)
                ->assertJsonPath('inscription.confirme_par_utilisateur_id', $tresorier->id)
                ->assertJsonPath('inscription.date_expiration_paiement', null)
                ->assertJsonPath('operation.type_operation', TypeOperation::RECETTE->value)
                ->assertJsonPath('operation.categorie', 'Billetterie')
                ->assertJsonPath('operation.montant', '120.25')
                ->assertJsonPath('operation.montant_centimes', 12025)
                ->assertJsonPath('operation.inscription_id', $inscriptionId)
                ->assertJsonPath('operation.est_verrouillee', true)
                ->assertJsonPath('evenement.inscrits_count', 1)
                ->assertJsonPath('evenement.en_attente_paiement_count', 0);

            $operationId = $confirmRes->json('operation.id');

            // Vérification trace d'audit créée
            $this->assertDatabaseHas('operations_financieres_audits', [
                'operation_financiere_id' => $operationId,
                'utilisateur_id' => $tresorier->id,
                'action' => ActionAuditTresorerie::CREATION->value,
            ]);

            // Prévention double confirmation -> 409 ALREADY_CONFIRMED, toujours 1 seule recette
            $this->postJson("/api/inscriptions/{$inscriptionId}/confirmer-paiement")
                ->assertStatus(409)
                ->assertJsonPath('code', 'ALREADY_CONFIRMED');

            $this->assertSame(1, OperationFinanciere::where('inscription_id', $inscriptionId)->count());

            // Contrainte UNIQUE DB empêche toute deuxième recette pour la même inscription
            $this->expectException(QueryException::class);
            OperationFinanciere::create([
                'type_operation' => TypeOperation::RECETTE,
                'description' => 'Doublon interdit',
                'categorie' => 'Billetterie',
                'montant' => '120.25',
                'date_operation' => now()->format('Y-m-d'),
                'inscription_id' => $inscriptionId,
                'utilisateur_id' => $tresorier->id,
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_pending_request_expires_after_24h_releases_seat_and_cannot_be_confirmed(): void
    {
        $baseNow = Carbon::parse('2027-06-01 09:00:00');
        Carbon::setTestNow($baseNow);

        try {
            $president = $this->createUser(Role::PRESIDENT, 'president@uiz.ma', '22500001');
            $tresorier = $this->createUser(Role::TRESORIER, 'tresorier@uiz.ma', '22500003');
            $e1 = $this->createUser(Role::ETUDIANT, 'e1@etu.uiz.ma', '22600001');
            $e2 = $this->createUser(Role::ETUDIANT, 'e2@etu.uiz.ma', '22600002');

            $event = $this->createEvent($president, '40.00', 1, $baseNow->copy()->addDays(10));

            Sanctum::actingAs($e1);
            $reg = $this->postJson("/api/evenements/{$event->id}/inscription")->assertCreated();
            $inscriptionId = $reg->json('inscription.id');

            // Avancer de 24h01 -> demande expirée automatiquement
            Carbon::setTestNow($baseNow->copy()->addHours(24)->addMinute());

            // Le Trésorier ne peut plus confirmer -> 422 PAYMENT_EXPIRED et statut passe à EXPIREE en DB
            Sanctum::actingAs($tresorier);
            $this->postJson("/api/inscriptions/{$inscriptionId}/confirmer-paiement")
                ->assertStatus(422)
                ->assertJsonPath('code', 'PAYMENT_EXPIRED');

            $this->assertDatabaseHas('inscriptions', [
                'id' => $inscriptionId,
                'statut' => StatutInscription::EXPIREE->value,
            ]);
            $this->assertSame(0, OperationFinanciere::count());

            // La place est libérée : Étudiant 2 peut désormais réserver
            Sanctum::actingAs($e2);
            $this->postJson("/api/evenements/{$event->id}/inscription")
                ->assertCreated()
                ->assertJsonPath('inscription.statut', StatutInscription::EN_ATTENTE_PAIEMENT->value)
                ->assertJsonPath('evenement.places_restantes', 0);

            // Commande Artisan planifiée fonctionne également
            Carbon::setTestNow($baseNow->copy()->addHours(49));
            $this->artisan('inscriptions:expirer-paiements')
                ->assertSuccessful();

            $this->assertSame(
                2,
                Inscription::where('evenement_id', $event->id)
                    ->where('statut', StatutInscription::EXPIREE->value)
                    ->count()
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_payment_confirmation_rolls_back_completely_if_treasury_receipt_creation_fails(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'president@uiz.ma', '22500001');
        $tresorier = $this->createUser(Role::TRESORIER, 'tresorier@uiz.ma', '22500003');
        $etudiant = $this->createUser(Role::ETUDIANT, 'e1@etu.uiz.ma', '22600001');
        $event = $this->createEvent($president, '60.00', 10);

        Sanctum::actingAs($etudiant);
        $reg = $this->postJson("/api/evenements/{$event->id}/inscription")->assertCreated();
        $inscriptionId = $reg->json('inscription.id');

        // Simuler un échec de création de recette en Trésorerie
        $mockTresorerie = Mockery::mock(TresorerieService::class)->makePartial();
        $mockTresorerie->shouldReceive('createForConfirmedInscription')
            ->once()
            ->andThrow(new \RuntimeException('Simulated treasury write failure'));
        $this->app->instance(TresorerieService::class, $mockTresorerie);

        Sanctum::actingAs($tresorier);
        $this->postJson("/api/inscriptions/{$inscriptionId}/confirmer-paiement")
            ->assertStatus(500);

        // Rollback complet vérifié : l'inscription reste EN_ATTENTE_PAIEMENT et aucune recette n'existe
        $fresh = Inscription::findOrFail($inscriptionId);
        $this->assertSame(StatutInscription::EN_ATTENTE_PAIEMENT, $fresh->statut);
        $this->assertNull($fresh->date_confirmation_paiement);
        $this->assertNull($fresh->confirme_par_utilisateur_id);
        $this->assertNotNull($fresh->date_expiration_paiement);
        $this->assertSame(0, OperationFinanciere::count());
    }

    public function test_cancellation_preserves_history_and_never_deletes_confirmed_treasury_receipt(): void
    {
        $baseNow = Carbon::parse('2027-07-01 10:00:00');
        Carbon::setTestNow($baseNow);

        try {
            $president = $this->createUser(Role::PRESIDENT, 'president@uiz.ma', '22500001');
            $secretaire = $this->createUser(Role::SECRETAIRE, 'secretaire@uiz.ma', '22500002');
            $tresorier = $this->createUser(Role::TRESORIER, 'tresorier@uiz.ma', '22500003');
            $e1 = $this->createUser(Role::ETUDIANT, 'e1@etu.uiz.ma', '22600001');
            $e2 = $this->createUser(Role::ETUDIANT, 'e2@etu.uiz.ma', '22600002');

            $event = $this->createEvent($president, '90.00', 5, $baseNow->copy()->addDays(5));

            // e1 demande puis annule avant paiement -> place libérée
            Sanctum::actingAs($e1);
            $this->postJson("/api/evenements/{$event->id}/inscription")->assertCreated();
            $this->deleteJson("/api/evenements/{$event->id}/inscription")
                ->assertOk()
                ->assertJsonPath('inscription.statut', StatutInscription::ANNULEE->value)
                ->assertJsonPath('evenement.places_restantes', 5);

            // e2 demande, Trésorier confirme, puis e2 annule (> 24h avant)
            Sanctum::actingAs($e2);
            $reg2 = $this->postJson("/api/evenements/{$event->id}/inscription")->assertCreated();
            $ins2Id = $reg2->json('inscription.id');

            Sanctum::actingAs($tresorier);
            $conf2 = $this->postJson("/api/inscriptions/{$ins2Id}/confirmer-paiement")->assertOk();
            $opId = $conf2->json('operation.id');

            // Le Trésorier ne peut ni modifier ni supprimer directement une recette issue d'une inscription
            $this->deleteJson("/api/operations-financieres/{$opId}")
                ->assertForbidden()
                ->assertJsonPath('code', 'INSCRIPTION_RECEIPT_IMMUTABLE');

            Sanctum::actingAs($e2);
            $this->deleteJson("/api/evenements/{$event->id}/inscription")
                ->assertOk()
                ->assertJsonPath('inscription.statut', StatutInscription::ANNULEE->value);

            // La recette en Trésorerie est strictement conservée (pas de suppression silencieuse)
            $this->assertDatabaseHas('operations_financieres', [
                'id' => $opId,
                'inscription_id' => $ins2Id,
                'montant' => '90.00',
            ]);

            // Président et Secrétaire consultent le détail des inscriptions en lecture seule
            foreach ([$president, $secretaire] as $manager) {
                Sanctum::actingAs($manager);
                $this->getJson("/api/gestion/evenements/{$event->id}/inscriptions")
                    ->assertOk()
                    ->assertJsonPath('counts.cancelled', 2)
                    ->assertJsonPath('counts.total', 2);
            }

            // Président consulte la Trésorerie (lecture seule) et voit bien la recette de 90.00 DH
            Sanctum::actingAs($president);
            $this->getJson('/api/operations-financieres')
                ->assertOk()
                ->assertJsonPath('synthese.total_recettes', '90.00');
        } finally {
            Carbon::setTestNow();
        }
    }
}
