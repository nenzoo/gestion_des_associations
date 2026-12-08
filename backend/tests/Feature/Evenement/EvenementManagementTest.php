<?php

namespace Tests\Feature\Evenement;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EvenementManagementTest extends TestCase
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

    public function test_public_catalog_excludes_drafts_and_filters_published_past_and_cancelled_events(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', '22610482');

        $publie = Evenement::create([
            'titre' => 'Atelier Laravel',
            'description' => 'Atelier pratique.',
            'date_evenement' => now()->addDays(5),
            'lieu' => 'Salle B204',
            'categorie' => 'Atelier',
            'capacite_max' => 30,
            'tarif' => '0.00',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);

        $brouillon = Evenement::create([
            'titre' => 'Projet secret en brouillon',
            'description' => '',
            'date_evenement' => now()->addDays(20),
            'lieu' => '',
            'categorie' => null,
            'capacite_max' => 50,
            'tarif' => '0.00',
            'statut' => StatutEvenement::BROUILLON,
            'utilisateur_id' => $president->id,
        ]);

        // Stocké A_VENIR mais date dépassée -> qualifié passé sans muter la colonne statut en DB
        $passeNonBascule = Evenement::create([
            'titre' => 'Conférence passée hier',
            'description' => 'Déjà terminée.',
            'date_evenement' => now()->subHours(5),
            'lieu' => 'Amphi A',
            'categorie' => 'Atelier',
            'capacite_max' => 40,
            'tarif' => '5.50',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);

        $annule = Evenement::create([
            'titre' => 'Soirée annulée',
            'description' => 'Annulée par le bureau.',
            'date_evenement' => now()->addDays(8),
            'lieu' => 'La Sucrière',
            'categorie' => 'Soirée',
            'capacite_max' => 100,
            'tarif' => '12.00',
            'statut' => StatutEvenement::ANNULE,
            'utilisateur_id' => $president->id,
        ]);

        // Catalogue public par défaut : uniquement A_VENIR futurs (pas de brouillon, pas de passé, pas d'annulé)
        $this->getJson('/api/evenements')
            ->assertOk()
            ->assertJsonCount(1, 'evenements')
            ->assertJsonPath('evenements.0.id', $publie->id)
            ->assertJsonPath('evenements.0.statut_effectif', 'A_VENIR')
            ->assertJsonPath('evenements.0.tarif', '0.00');

        // Détail d'un brouillon invisible au public et à l'étudiant -> 404
        $this->getJson("/api/evenements/{$brouillon->id}")->assertStatus(404);
        Sanctum::actingAs($etudiant);
        $this->getJson("/api/evenements/{$brouillon->id}")->assertStatus(404);

        // Vue gestion Présidente : onglets UPCOMING, DRAFTS, PAST, CANCELLED + compteurs exacts
        Sanctum::actingAs($president);
        $this->getJson("/api/evenements/{$brouillon->id}")->assertOk();

        $this->getJson('/api/gestion/evenements?tab=UPCOMING')
            ->assertOk()
            ->assertJsonCount(1, 'evenements')
            ->assertJsonPath('counts.upcoming', 1)
            ->assertJsonPath('counts.drafts', 1)
            ->assertJsonPath('counts.past', 1)
            ->assertJsonPath('counts.cancelled', 1);

        $this->getJson('/api/gestion/evenements?tab=DRAFTS')
            ->assertOk()
            ->assertJsonCount(1, 'evenements')
            ->assertJsonPath('evenements.0.id', $brouillon->id);

        $this->getJson('/api/gestion/evenements?tab=PAST')
            ->assertOk()
            ->assertJsonCount(1, 'evenements')
            ->assertJsonPath('evenements.0.id', $passeNonBascule->id)
            ->assertJsonPath('evenements.0.statut', 'A_VENIR')
            ->assertJsonPath('evenements.0.statut_effectif', 'TERMINE');

        // La colonne statut en base n'a pas été mutée silencieusement
        $this->assertSame(StatutEvenement::A_VENIR, $passeNonBascule->fresh()->statut);

        $this->getJson('/api/gestion/evenements?tab=CANCELLED')
            ->assertOk()
            ->assertJsonCount(1, 'evenements')
            ->assertJsonPath('evenements.0.id', $annule->id);
    }

    public function test_incomplete_draft_can_be_saved_and_cannot_be_published_with_past_date_or_missing_fields(): void
    {
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510240');
        Sanctum::actingAs($secretaire);

        // Création d'un brouillon incomplet (description/lieu vides, catégorie nulle, date passée) -> 201 autorisé
        $draftResponse = $this->postJson('/api/evenements', [
            'statut' => 'BROUILLON',
            'titre' => 'Idée de forum étudiant',
            'description' => '',
            'lieu' => '',
            'categorie' => null,
            'date_evenement' => now()->subDays(2)->toIso8601String(),
        ]);

        $draftResponse->assertCreated()
            ->assertJsonPath('evenement.statut', 'BROUILLON')
            ->assertJsonPath('evenement.categorie', null);

        $draftId = $draftResponse->json('evenement.id');

        // Tentative de publication avec champs incomplets -> 422
        $this->putJson("/api/evenements/{$draftId}", [
            'publier' => true,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'INCOMPLETE_EVENT');

        // Tentative de publication avec date passée -> 422 PAST_EVENT_DATE
        $this->putJson("/api/evenements/{$draftId}", [
            'publier' => true,
            'description' => 'Description complète du forum.',
            'lieu' => 'Hall B',
            'categorie' => 'Atelier',
            'capacite_max' => 45,
            'tarif' => '0.00',
            'date_evenement' => now()->subHour()->toIso8601String(),
        ])->assertStatus(422)
            ->assertJsonPath('code', 'PAST_EVENT_DATE');

        // Publication valide avec date future -> 200 A_VENIR
        $this->putJson("/api/evenements/{$draftId}", [
            'publier' => true,
            'description' => 'Description complète du forum.',
            'lieu' => 'Hall B',
            'categorie' => 'Atelier',
            'capacite_max' => 45,
            'tarif' => '5.50',
            'date_evenement' => now()->addDays(12)->toIso8601String(),
        ])->assertOk()
            ->assertJsonPath('evenement.statut', 'A_VENIR')
            ->assertJsonPath('evenement.categorie', 'Atelier')
            ->assertJsonPath('evenement.tarif', '5.50');
    }

    public function test_updating_capacity_cannot_go_below_active_registrations(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $etu1 = $this->createUser(Role::ETUDIANT, 'etu1@univ-lyon2.fr', '22610001');
        $etu2 = $this->createUser(Role::ETUDIANT, 'etu2@univ-lyon2.fr', '22610002');
        $etu3 = $this->createUser(Role::ETUDIANT, 'etu3@univ-lyon2.fr', '22610003');

        $evenement = Evenement::create([
            'titre' => 'Atelier Design',
            'description' => 'Initiation UI.',
            'date_evenement' => now()->addDays(10),
            'lieu' => 'Salle 102',
            'categorie' => 'Atelier',
            'capacite_max' => 10,
            'tarif' => '0.00',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);

        // 2 inscriptions ACTIVE + 1 inscription ANNULEE
        Inscription::create(['utilisateur_id' => $etu1->id, 'evenement_id' => $evenement->id, 'statut' => StatutInscription::ACTIVE]);
        Inscription::create(['utilisateur_id' => $etu2->id, 'evenement_id' => $evenement->id, 'statut' => StatutInscription::ACTIVE]);
        Inscription::create(['utilisateur_id' => $etu3->id, 'evenement_id' => $evenement->id, 'statut' => StatutInscription::ANNULEE]);

        Sanctum::actingAs($president);

        // Réduction à 1 (< 2 inscrits actifs) -> 422 CAPACITY_BELOW_REGISTRATIONS
        $this->putJson("/api/evenements/{$evenement->id}", [
            'capacite_max' => 1,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'CAPACITY_BELOW_REGISTRATIONS');

        // Réduction exactement à 2 (== 2 inscrits actifs) -> 200 OK
        $this->putJson("/api/evenements/{$evenement->id}", [
            'capacite_max' => 2,
        ])->assertOk()
            ->assertJsonPath('evenement.capacite_max', 2)
            ->assertJsonPath('evenement.places_restantes', 0)
            ->assertJsonPath('evenement.est_complet', true);
    }

    public function test_cancel_event_cancels_active_inscriptions_and_delete_is_blocked_even_with_cancelled_inscription(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', '22610482');

        $eventSansInscription = Evenement::create([
            'titre' => 'Brouillon supprimable',
            'description' => '',
            'date_evenement' => now()->addDays(10),
            'lieu' => '',
            'categorie' => null,
            'capacite_max' => 20,
            'tarif' => '0.00',
            'statut' => StatutEvenement::BROUILLON,
            'utilisateur_id' => $president->id,
        ]);

        $eventAvecInscriptionAnnulee = Evenement::create([
            'titre' => 'Événement avec historique annulé',
            'description' => 'Contient une inscription ANNULEE.',
            'date_evenement' => now()->addDays(12),
            'lieu' => 'Salle 200',
            'categorie' => 'Atelier',
            'capacite_max' => 25,
            'tarif' => '0.00',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);

        Inscription::create([
            'utilisateur_id' => $etudiant->id,
            'evenement_id' => $eventAvecInscriptionAnnulee->id,
            'statut' => StatutInscription::ANNULEE,
        ]);

        $eventAvecInscriptionActive = Evenement::create([
            'titre' => 'Événement à annuler',
            'description' => 'Contient une inscription ACTIVE.',
            'date_evenement' => now()->addDays(14),
            'lieu' => 'Amphi B',
            'categorie' => 'Solidarité',
            'capacite_max' => 50,
            'tarif' => '0.00',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);

        $inscriptionActive = Inscription::create([
            'utilisateur_id' => $etudiant->id,
            'evenement_id' => $eventAvecInscriptionActive->id,
            'statut' => StatutInscription::ACTIVE,
        ]);

        Sanctum::actingAs($president);

        // 1. Suppression physique autorisée uniquement si 0 inscription
        $this->deleteJson("/api/evenements/{$eventSansInscription->id}")
            ->assertOk();
        $this->assertDatabaseMissing('evenements', ['id' => $eventSansInscription->id]);

        // 2. Suppression physique INTERDITE même si seule une inscription ANNULEE existe -> 409 EVENT_HAS_INSCRIPTIONS
        $this->deleteJson("/api/evenements/{$eventAvecInscriptionAnnulee->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'EVENT_HAS_INSCRIPTIONS');
        $this->assertDatabaseHas('evenements', ['id' => $eventAvecInscriptionAnnulee->id]);

        // 3. Suppression physique INTERDITE si inscription ACTIVE -> 409 EVENT_HAS_INSCRIPTIONS
        $this->deleteJson("/api/evenements/{$eventAvecInscriptionActive->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'EVENT_HAS_INSCRIPTIONS');

        // 4. Annulation logique -> statut ANNULE + inscription ACTIVE passée à ANNULEE
        $this->postJson("/api/evenements/{$eventAvecInscriptionActive->id}/annuler")
            ->assertOk()
            ->assertJsonPath('evenement.statut', 'ANNULE')
            ->assertJsonPath('cancelled_inscriptions_count', 1);

        $this->assertSame(StatutEvenement::ANNULE, $eventAvecInscriptionActive->fresh()->statut);
        $this->assertSame(StatutInscription::ANNULEE, $inscriptionActive->fresh()->statut);
    }

    public function test_role_authorizations_on_event_management_endpoints(): void
    {
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', '22610482');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', '22510851');
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510240');

        foreach ([$etudiant, $tresorier, $admin] as $unauthorizedUser) {
            Sanctum::actingAs($unauthorizedUser);
            $this->getJson('/api/gestion/evenements')
                ->assertStatus(403)
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->postJson('/api/evenements', [
                'titre' => 'Test interdit',
                'statut' => 'BROUILLON',
            ])->assertStatus(403)
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        }

        foreach ([$president, $secretaire] as $authorizedUser) {
            Sanctum::actingAs($authorizedUser);
            $this->getJson('/api/gestion/evenements')->assertOk();
        }
    }
}
