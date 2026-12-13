<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Models\Annonce;
use App\Models\Utilisateur;
use App\Services\AnnonceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnnonceApiTest extends TestCase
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

    public function test_public_listing_and_detail_are_accessible_without_auth_with_ordering_filters_and_limit(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');

        $ancienne = Annonce::create([
            'titre' => 'Ancienne permanence',
            'categorie' => 'Permanence',
            'contenu' => 'Permanence du mois dernier dans le hall central.',
            'date_publication' => now()->subDays(5),
            'utilisateur_id' => $president->id,
        ]);

        $memeDateA = Annonce::create([
            'titre' => 'Collecte solidaire campus',
            'categorie' => 'Solidarité',
            'contenu' => 'Grande collecte solidaire au bâtiment C toute la semaine.',
            'date_publication' => now()->subDay(),
            'utilisateur_id' => $president->id,
        ]);

        $memeDateB = Annonce::create([
            'titre' => 'Assemblée générale annuelle',
            'categorie' => 'Vie associative',
            'contenu' => 'Venez participer à notre assemblée générale en amphi B.',
            'date_publication' => $memeDateA->date_publication,
            'utilisateur_id' => $president->id,
        ]);

        // Tri date_publication DESC, id DESC
        $response = $this->getJson('/api/annonces');
        $response->assertOk()
            ->assertJsonPath('total_count', 3)
            ->assertJsonPath('annonces.0.id', $memeDateB->id)
            ->assertJsonPath('annonces.1.id', $memeDateA->id)
            ->assertJsonPath('annonces.2.id', $ancienne->id)
            ->assertJsonPath('annonces.0.auteur.nom_complet', 'Prenom NomPRESIDENT');

        // Filtre par catégorie : total_published_count reste le total global publié
        $this->getJson('/api/annonces?categorie=Solidarit%C3%A9')
            ->assertOk()
            ->assertJsonCount(1, 'annonces')
            ->assertJsonPath('total_count', 1)
            ->assertJsonPath('total_published_count', 3)
            ->assertJsonPath('annonces.0.id', $memeDateA->id);

        // Filtre par recherche
        $this->getJson('/api/annonces?search=assembl%C3%A9e')
            ->assertOk()
            ->assertJsonCount(1, 'annonces')
            ->assertJsonPath('total_count', 1)
            ->assertJsonPath('total_published_count', 3)
            ->assertJsonPath('annonces.0.id', $memeDateB->id);

        // Limite explicite (ex: HomePage limit=2)
        $this->getJson('/api/annonces?limit=2')
            ->assertOk()
            ->assertJsonCount(2, 'annonces')
            ->assertJsonPath('annonces.0.id', $memeDateB->id)
            ->assertJsonPath('annonces.1.id', $memeDateA->id);

        // Détail public
        $this->getJson("/api/annonces/{$memeDateA->id}")
            ->assertOk()
            ->assertJsonPath('annonce.id', $memeDateA->id)
            ->assertJsonPath('annonce.categorie', 'Solidarité');
    }

    public function test_public_limit_is_capped_server_side(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma-limit@univ-lyon2.fr', '22510102');

        for ($i = 1; $i <= AnnonceService::MAX_PUBLIC_LIMIT + 5; $i++) {
            Annonce::create([
                'titre' => "Annonce numéro {$i}",
                'categorie' => 'Campus',
                'contenu' => "Contenu détaillé de l'annonce numéro {$i} pour le campus.",
                'date_publication' => now()->subMinutes($i),
                'utilisateur_id' => $president->id,
            ]);
        }

        $this->getJson('/api/annonces?limit=9999')
            ->assertOk()
            ->assertJsonCount(AnnonceService::MAX_PUBLIC_LIMIT, 'annonces');
    }

    public function test_president_and_secretaire_can_perform_full_crud_with_immutable_author_and_date(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma-crud@univ-lyon2.fr', '22510103');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'clara-crud@univ-lyon2.fr', '22510104');
        $autre = $this->createUser(Role::ETUDIANT, 'manon-crud@univ-lyon2.fr', '22510105');

        // Création par PRESIDENT avec tentative d'usurpation de date_publication et utilisateur_id
        Sanctum::actingAs($president);
        $createResponse = $this->postJson('/api/annonces', [
            'type_publication' => 'ANNONCE_COURTE',
            'titre' => 'Ouverture des inscriptions printemps',
            'resume' => 'Les ateliers de printemps ouvrent cette semaine sur le campus.',
            'categorie' => 'Événements',
            'contenu' => 'Les inscriptions aux ateliers de printemps ouvrent cette semaine.',
            'utilisateur_id' => $autre->id,
            'date_publication' => '2020-01-01T00:00:00Z',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('annonce.type_publication', 'ANNONCE_COURTE')
            ->assertJsonPath('annonce.titre', 'Ouverture des inscriptions printemps')
            ->assertJsonPath('annonce.resume', 'Les ateliers de printemps ouvrent cette semaine sur le campus.')
            ->assertJsonPath('annonce.categorie', 'Événements')
            ->assertJsonPath('annonce.utilisateur_id', $president->id);

        $annonceId = $createResponse->json('annonce.id');
        $originalDate = Annonce::findOrFail($annonceId)->date_publication?->toIso8601String();
        $this->assertNotSame('2020-01-01T00:00:00+00:00', $originalDate);

        // Modification par SECRETAIRE : date_publication et utilisateur_id restent strictement inchangés
        Sanctum::actingAs($secretaire);
        $this->travel(2)->hours();

        $updateResponse = $this->putJson("/api/annonces/{$annonceId}", [
            'type_publication' => 'ANNONCE_COURTE',
            'titre' => 'Inscriptions printemps prolongées',
            'resume' => 'Prolongation des inscriptions jusqu’à vendredi soir.',
            'categorie' => 'Vie associative',
            'contenu' => 'Les inscriptions sont finalement prolongées jusqu’à vendredi soir.',
            'utilisateur_id' => $secretaire->id,
            'date_publication' => '2030-05-05T12:00:00Z',
        ]);

        $updateResponse->assertOk()
            ->assertJsonPath('annonce.titre', 'Inscriptions printemps prolongées')
            ->assertJsonPath('annonce.categorie', 'Vie associative')
            ->assertJsonPath('annonce.utilisateur_id', $president->id);

        $refreshed = Annonce::findOrFail($annonceId);
        $this->assertSame($president->id, $refreshed->utilisateur_id);
        $this->assertSame($originalDate, $refreshed->date_publication?->toIso8601String());

        // Suppression par SECRETAIRE
        $this->deleteJson("/api/annonces/{$annonceId}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $annonceId);

        $this->assertDatabaseMissing('annonces', ['id' => $annonceId]);
    }

    public function test_unauthorized_roles_and_revoked_accounts_cannot_mutate_announcements(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma-auth@univ-lyon2.fr', '22510110');
        $etudiant = $this->createUser(Role::ETUDIANT, 'etu-auth@univ-lyon2.fr', '22510111');
        $tresorier = $this->createUser(Role::TRESORIER, 'tres-auth@univ-lyon2.fr', '22510112');
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin-auth@univ-lyon2.fr', null);
        $revokedPresident = $this->createUser(
            Role::PRESIDENT,
            'revoked-auth@univ-lyon2.fr',
            '22510113',
            StatutAdhesion::REVOQUEE,
        );

        $annonce = Annonce::create([
            'titre' => 'Annonce protégée',
            'categorie' => 'Campus',
            'contenu' => 'Cette annonce ne doit être modifiée que par la présidence ou le secrétariat.',
            'date_publication' => now(),
            'utilisateur_id' => $president->id,
        ]);

        $payload = [
            'type_publication' => 'ANNONCE_COURTE',
            'titre' => 'Tentative non autorisée',
            'resume' => 'Résumé de tentative non autorisée.',
            'categorie' => 'Campus',
            'contenu' => 'Contenu suffisamment long pour passer la validation si autorisé.',
        ];

        // Visiteur non authentifié -> 401
        $this->postJson('/api/annonces', $payload)->assertUnauthorized();
        $this->putJson("/api/annonces/{$annonce->id}", $payload)->assertUnauthorized();
        $this->deleteJson("/api/annonces/{$annonce->id}")->assertUnauthorized();

        // Rôles interdits -> 403 FORBIDDEN_ROLE
        foreach ([$etudiant, $tresorier, $admin] as $user) {
            Sanctum::actingAs($user);
            $this->postJson('/api/annonces', $payload)
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->putJson("/api/annonces/{$annonce->id}", $payload)
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->deleteJson("/api/annonces/{$annonce->id}")
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        }

        // Compte révoqué -> 403 MEMBERSHIP_REVOKED
        Sanctum::actingAs($revokedPresident);
        $this->postJson('/api/annonces', $payload)
            ->assertForbidden()
            ->assertJsonPath('code', 'MEMBERSHIP_REVOKED');
    }

    public function test_announcement_validation_rejects_invalid_categories_and_fields(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma-val@univ-lyon2.fr', '22510120');
        Sanctum::actingAs($president);

        $this->postJson('/api/annonces', [
            'titre' => 'Ab',
            'resume' => '',
            'categorie' => 'Catégorie Inventée',
            'contenu' => '',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['titre', 'resume', 'categorie', 'contenu']);

        $this->postJson('/api/annonces', [
            'titre' => 'Titre valide',
            'contenu' => 'Contenu suffisamment long pour une annonce associative.',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['categorie', 'resume']);
    }
}
