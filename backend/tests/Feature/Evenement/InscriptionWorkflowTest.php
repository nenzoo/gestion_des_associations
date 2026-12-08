<?php

namespace Tests\Feature\Evenement;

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

class InscriptionWorkflowTest extends TestCase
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
        ]);
    }

    public function test_student_can_register_cancel_before_24h_and_reactivate_same_row_with_updated_date(): void
    {
        $baseNow = Carbon::parse('2027-03-01 10:00:00');
        Carbon::setTestNow($baseNow);

        try {
            $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
            $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', '22610482');

            $evenement = Evenement::create([
                'titre' => 'Campus solidaire',
                'description' => 'Action solidaire.',
                'date_evenement' => $baseNow->copy()->addDays(5),
                'lieu' => 'Maison des étudiants',
                'categorie' => 'Solidarité',
                'capacite_max' => 10,
                'tarif' => '0.00',
                'statut' => StatutEvenement::A_VENIR,
                'utilisateur_id' => $president->id,
            ]);

            Sanctum::actingAs($etudiant);

            // 1. Inscription initiale -> 201
            $firstRegister = $this->postJson("/api/evenements/{$evenement->id}/inscription");
            $firstRegister->assertCreated()
                ->assertJsonPath('reactivated', false)
                ->assertJsonPath('inscription.statut', 'ACTIVE')
                ->assertJsonPath('evenement.inscrits_count', 1)
                ->assertJsonPath('evenement.places_restantes', 9)
                ->assertJsonPath('evenement.est_inscrit', true);

            $inscriptionId = $firstRegister->json('inscription.id');
            $firstDateInscription = Carbon::parse($firstRegister->json('inscription.date_inscription'));

            // 2. Double inscription active refusée -> 409 ALREADY_REGISTERED
            $this->postJson("/api/evenements/{$evenement->id}/inscription")
                ->assertStatus(409)
                ->assertJsonPath('code', 'ALREADY_REGISTERED');

            // 3. Annulation (> 24 h avant) -> 200, statut ANNULEE conservé en DB (pas de DELETE)
            $this->deleteJson("/api/evenements/{$evenement->id}/inscription")
                ->assertOk()
                ->assertJsonPath('inscription.id', $inscriptionId)
                ->assertJsonPath('inscription.statut', 'ANNULEE')
                ->assertJsonPath('evenement.inscrits_count', 0)
                ->assertJsonPath('evenement.places_restantes', 10);

            $this->assertDatabaseHas('inscriptions', [
                'id' => $inscriptionId,
                'statut' => StatutInscription::ANNULEE->value,
            ]);

            // 4. Réactivation 2 heures plus tard -> même ligne (même id), date_inscription mise à jour, aucun doublon
            Carbon::setTestNow($baseNow->copy()->addHours(2));

            $reactivate = $this->postJson("/api/evenements/{$evenement->id}/inscription");
            $reactivate->assertOk()
                ->assertJsonPath('reactivated', true)
                ->assertJsonPath('inscription.id', $inscriptionId)
                ->assertJsonPath('inscription.statut', 'ACTIVE')
                ->assertJsonPath('evenement.inscrits_count', 1);

            $newDateInscription = Carbon::parse($reactivate->json('inscription.date_inscription'));
            $this->assertTrue($newDateInscription->greaterThan($firstDateInscription));

            $this->assertSame(
                1,
                Inscription::where('utilisateur_id', $etudiant->id)
                    ->where('evenement_id', $evenement->id)
                    ->count()
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cancellation_is_blocked_within_24_hours_of_event_start(): void
    {
        $now = Carbon::parse('2027-04-10 14:00:00');
        Carbon::setTestNow($now);

        try {
            $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
            $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', '22610482');

            $evenementProche = Evenement::create([
                'titre' => 'Atelier demain',
                'description' => 'Moins de 24h.',
                'date_evenement' => $now->copy()->addHours(23),
                'lieu' => 'Salle B204',
                'categorie' => 'Atelier',
                'capacite_max' => 20,
                'tarif' => '0.00',
                'statut' => StatutEvenement::A_VENIR,
                'utilisateur_id' => $president->id,
            ]);

            Inscription::create([
                'utilisateur_id' => $etudiant->id,
                'evenement_id' => $evenementProche->id,
                'statut' => StatutInscription::ACTIVE,
                'date_inscription' => $now->copy()->subDays(3),
            ]);

            Sanctum::actingAs($etudiant);

            $this->deleteJson("/api/evenements/{$evenementProche->id}/inscription")
                ->assertStatus(422)
                ->assertJsonPath('code', 'CANCELLATION_DEADLINE_PASSED');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_registration_rejected_on_full_cancelled_finished_draft_and_past_events(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $etu1 = $this->createUser(Role::ETUDIANT, 'etu1@univ-lyon2.fr', '22610001');
        $etu2 = $this->createUser(Role::ETUDIANT, 'etu2@univ-lyon2.fr', '22610002');

        $complet = Evenement::create([
            'titre' => 'Complet',
            'description' => '1 place.',
            'date_evenement' => now()->addDays(5),
            'lieu' => 'Salle 1',
            'categorie' => 'Atelier',
            'capacite_max' => 1,
            'tarif' => '0.00',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);
        Inscription::create(['utilisateur_id' => $etu1->id, 'evenement_id' => $complet->id, 'statut' => StatutInscription::ACTIVE]);

        $annule = Evenement::create([
            'titre' => 'Annulé',
            'description' => 'Annulé.',
            'date_evenement' => now()->addDays(5),
            'lieu' => 'Salle 2',
            'categorie' => 'Soirée',
            'capacite_max' => 10,
            'tarif' => '0.00',
            'statut' => StatutEvenement::ANNULE,
            'utilisateur_id' => $president->id,
        ]);

        $termine = Evenement::create([
            'titre' => 'Terminé',
            'description' => 'Terminé.',
            'date_evenement' => now()->subDays(3),
            'lieu' => 'Salle 3',
            'categorie' => 'Soirée',
            'capacite_max' => 10,
            'tarif' => '0.00',
            'statut' => StatutEvenement::TERMINE,
            'utilisateur_id' => $president->id,
        ]);

        $passeNonBascule = Evenement::create([
            'titre' => 'Passé mais A_VENIR en base',
            'description' => 'Déjà dépassé.',
            'date_evenement' => now()->subMinutes(10),
            'lieu' => 'Salle 4',
            'categorie' => 'Atelier',
            'capacite_max' => 10,
            'tarif' => '0.00',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);

        $brouillon = Evenement::create([
            'titre' => 'Brouillon',
            'description' => '',
            'date_evenement' => now()->addDays(5),
            'lieu' => '',
            'categorie' => null,
            'capacite_max' => 10,
            'tarif' => '0.00',
            'statut' => StatutEvenement::BROUILLON,
            'utilisateur_id' => $president->id,
        ]);

        Sanctum::actingAs($etu2);

        $this->postJson("/api/evenements/{$complet->id}/inscription")->assertStatus(409)->assertJsonPath('code', 'EVENT_FULL');
        $this->postJson("/api/evenements/{$annule->id}/inscription")->assertStatus(422)->assertJsonPath('code', 'EVENT_CANCELLED');
        $this->postJson("/api/evenements/{$termine->id}/inscription")->assertStatus(422)->assertJsonPath('code', 'EVENT_PAST');
        $this->postJson("/api/evenements/{$passeNonBascule->id}/inscription")->assertStatus(422)->assertJsonPath('code', 'EVENT_PAST');
        $this->postJson("/api/evenements/{$brouillon->id}/inscription")->assertStatus(422)->assertJsonPath('code', 'EVENT_NOT_PUBLISHED');
    }

    public function test_students_only_see_and_manage_their_own_registrations_and_non_students_are_forbidden(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510240');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', '22510851');
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $etu1 = $this->createUser(Role::ETUDIANT, 'etu1@univ-lyon2.fr', '22610001');
        $etu2 = $this->createUser(Role::ETUDIANT, 'etu2@univ-lyon2.fr', '22610002');

        $evenement = Evenement::create([
            'titre' => 'Hackathon Agora',
            'description' => '24h de code.',
            'date_evenement' => now()->addDays(10),
            'lieu' => 'Campus',
            'categorie' => 'Atelier',
            'capacite_max' => 50,
            'tarif' => '0.00',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);

        Inscription::create([
            'utilisateur_id' => $etu1->id,
            'evenement_id' => $evenement->id,
            'statut' => StatutInscription::ACTIVE,
        ]);

        // Etu2 ne voit pas l'inscription de Etu1 et ne peut pas l'annuler
        Sanctum::actingAs($etu2);
        $this->getJson('/api/mes-inscriptions')
            ->assertOk()
            ->assertJsonPath('confirmed_count', 0)
            ->assertJsonCount(1, 'suggestions');

        $this->deleteJson("/api/evenements/{$evenement->id}/inscription")
            ->assertStatus(404)
            ->assertJsonPath('code', 'REGISTRATION_NOT_FOUND');

        // Etu1 voit bien sa propre inscription
        Sanctum::actingAs($etu1);
        $this->getJson('/api/mes-inscriptions')
            ->assertOk()
            ->assertJsonPath('confirmed_count', 1)
            ->assertJsonPath('inscriptions.0.utilisateur_id', $etu1->id);

        // Les rôles non étudiants reçoivent 403 FORBIDDEN_ROLE sur les endpoints étudiants
        foreach ([$president, $secretaire, $tresorier, $admin] as $nonStudent) {
            Sanctum::actingAs($nonStudent);
            $this->getJson('/api/mes-inscriptions')->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->postJson("/api/evenements/{$evenement->id}/inscription")->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN_ROLE');
        }
    }
}
