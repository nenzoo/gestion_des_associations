<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutDemande;
use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Enums\TypeOperation;
use App\Models\Annonce;
use App\Models\DemandeAdhesion;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\OperationFinanciere;
use App\Models\Utilisateur;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use ValueError;

class DatabaseSchemaAndModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_administrateur_without_demande_adhesion_and_with_auth_integration(): void
    {
        $admin = Utilisateur::create([
            'nom' => 'Dupont',
            'prenom' => 'Claire',
            'email' => 'admin@clubmanager.test',
            'mot_de_passe' => 'SecretPass123!',
            'telephone' => '0600000001',
            'numero_etudiant' => null,
            'role' => Role::ADMINISTRATEUR,
            'statut_adhesion' => null,
            'motif_revocation' => null,
            'date_revocation' => null,
            'demande_adhesion_id' => null,
        ]);

        $secondAdmin = Utilisateur::create([
            'nom' => 'Martin',
            'prenom' => 'Paul',
            'email' => 'admin2@clubmanager.test',
            'mot_de_passe' => 'SecretPass456!',
            'numero_etudiant' => null,
            'role' => Role::ADMINISTRATEUR,
            'statut_adhesion' => null,
            'demande_adhesion_id' => null,
        ]);

        $freshAdmin = $admin->fresh();

        $this->assertNotNull($freshAdmin);
        $this->assertSame(Role::ADMINISTRATEUR, $freshAdmin->role);
        $this->assertNull($freshAdmin->demande_adhesion_id);
        $this->assertNull($freshAdmin->demandeAdhesion);
        $this->assertNull($freshAdmin->statut_adhesion);
        $this->assertNull($freshAdmin->numero_etudiant);
        $this->assertTrue(Hash::check('SecretPass123!', $freshAdmin->mot_de_passe));
        $this->assertSame('mot_de_passe', $freshAdmin->getAuthPasswordName());
        $this->assertSame(Utilisateur::class, config('auth.providers.users.model'));
        $this->assertArrayNotHasKey('mot_de_passe', $freshAdmin->toArray());
        $this->assertArrayNotHasKey('remember_token', $freshAdmin->toArray());
        $this->assertNotSame($freshAdmin->id, $secondAdmin->id);
    }

    public function test_can_create_etudiant_linked_to_accepted_demande_adhesion(): void
    {
        $demandeAcceptee = DemandeAdhesion::create([
            'nom' => 'Laurent',
            'prenom' => 'Manon',
            'email' => 'manon.laurent@univ.test',
            'numero_etudiant' => 'ETU2026001',
            'date_demande' => Carbon::parse('2026-09-01 10:00:00'),
            'statut' => StatutDemande::ACCEPTEE,
        ]);

        $demandeEnAttente = DemandeAdhesion::create([
            'nom' => 'Bernard',
            'prenom' => 'Lucas',
            'email' => 'lucas.bernard@univ.test',
            'numero_etudiant' => 'ETU2026002',
            'date_demande' => Carbon::parse('2026-09-02 11:00:00'),
            'statut' => StatutDemande::EN_ATTENTE,
        ]);

        $etudiant = Utilisateur::create([
            'nom' => $demandeAcceptee->nom,
            'prenom' => $demandeAcceptee->prenom,
            'email' => $demandeAcceptee->email,
            'mot_de_passe' => 'EtudiantPass123!',
            'numero_etudiant' => $demandeAcceptee->numero_etudiant,
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
            'demande_adhesion_id' => $demandeAcceptee->id,
        ]);

        $this->assertSame($demandeAcceptee->id, $etudiant->demandeAdhesion->id);
        $this->assertSame(StatutDemande::ACCEPTEE, $etudiant->demandeAdhesion->statut);
        $this->assertSame($etudiant->id, $demandeAcceptee->utilisateur->id);
        $this->assertSame(StatutAdhesion::ACTIVE, $etudiant->statut_adhesion);
        $this->assertNull($demandeEnAttente->utilisateur);
    }

    public function test_cannot_link_two_utilisateurs_to_same_demande_adhesion(): void
    {
        $demande = DemandeAdhesion::create([
            'nom' => 'Benali',
            'prenom' => 'Adam',
            'email' => 'adam.benali@univ.test',
            'numero_etudiant' => 'ETU2026010',
            'date_demande' => now(),
            'statut' => StatutDemande::ACCEPTEE,
        ]);

        Utilisateur::create([
            'nom' => 'Benali',
            'prenom' => 'Adam',
            'email' => 'adam.benali@univ.test',
            'mot_de_passe' => 'Password123!',
            'numero_etudiant' => 'ETU2026010',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
            'demande_adhesion_id' => $demande->id,
        ]);

        $this->expectException(QueryException::class);

        Utilisateur::create([
            'nom' => 'Autre',
            'prenom' => 'Etudiant',
            'email' => 'autre.etudiant@univ.test',
            'mot_de_passe' => 'Password123!',
            'numero_etudiant' => 'ETU2026011',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
            'demande_adhesion_id' => $demande->id,
        ]);
    }

    public function test_all_eloquent_relationships_and_restrict_on_delete_work_as_expected(): void
    {
        $president = Utilisateur::create([
            'nom' => 'Moreau',
            'prenom' => 'Sofia',
            'email' => 'presidente@clubmanager.test',
            'mot_de_passe' => 'PresidentPass123!',
            'role' => Role::PRESIDENT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);

        $tresorier = Utilisateur::create([
            'nom' => 'Roux',
            'prenom' => 'Karim',
            'email' => 'tresorier@clubmanager.test',
            'mot_de_passe' => 'TresorierPass123!',
            'role' => Role::TRESORIER,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);

        $demande = DemandeAdhesion::create([
            'nom' => 'Petit',
            'prenom' => 'Nadia',
            'email' => 'nadia.petit@univ.test',
            'numero_etudiant' => 'ETU2026020',
            'date_demande' => now(),
            'statut' => StatutDemande::ACCEPTEE,
        ]);

        $etudiant = Utilisateur::create([
            'nom' => 'Petit',
            'prenom' => 'Nadia',
            'email' => 'nadia.petit@univ.test',
            'mot_de_passe' => 'EtudiantPass123!',
            'numero_etudiant' => 'ETU2026020',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
            'demande_adhesion_id' => $demande->id,
        ]);

        $evenement = Evenement::create([
            'titre' => 'Hackathon Printemps',
            'description' => 'Compétition inter-filières de 24 heures.',
            'date_evenement' => Carbon::parse('2027-04-15 09:00:00'),
            'lieu' => 'Amphithéâtre B',
            'capacite_max' => 80,
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);

        $inscription = Inscription::create([
            'date_inscription' => Carbon::parse('2027-03-01 14:30:00'),
            'statut' => StatutInscription::ACTIVE,
            'utilisateur_id' => $etudiant->id,
            'evenement_id' => $evenement->id,
        ]);

        $annonce = Annonce::create([
            'titre' => 'Assemblée Générale',
            'contenu' => 'Convocation de tous les membres actifs.',
            'date_publication' => Carbon::parse('2027-02-20 08:00:00'),
            'utilisateur_id' => $president->id,
        ]);

        $operation = OperationFinanciere::create([
            'description' => 'Subvention universitaire annuelle',
            'montant' => '1250.50',
            'date_operation' => '2027-02-01',
            'type_operation' => TypeOperation::RECETTE,
            'utilisateur_id' => $tresorier->id,
        ]);

        // Relations Utilisateur <-> DemandeAdhesion
        $this->assertSame($demande->id, $etudiant->demandeAdhesion->id);
        $this->assertSame($etudiant->id, $demande->utilisateur->id);

        // Relations Utilisateur <-> Evenement
        $this->assertCount(1, $president->evenements);
        $this->assertSame($evenement->id, $president->evenements->first()->id);
        $this->assertSame($president->id, $evenement->utilisateur->id);

        // Relations Utilisateur & Evenement <-> Inscription
        $this->assertCount(1, $etudiant->inscriptions);
        $this->assertSame($inscription->id, $etudiant->inscriptions->first()->id);
        $this->assertCount(1, $evenement->inscriptions);
        $this->assertSame($inscription->id, $evenement->inscriptions->first()->id);
        $this->assertSame($etudiant->id, $inscription->utilisateur->id);
        $this->assertSame($evenement->id, $inscription->evenement->id);

        // Relations Utilisateur <-> Annonce
        $this->assertCount(1, $president->annonces);
        $this->assertSame($annonce->id, $president->annonces->first()->id);
        $this->assertSame($president->id, $annonce->utilisateur->id);

        // Relations Utilisateur <-> OperationFinanciere + précision DECIMAL(10,2)
        $this->assertCount(1, $tresorier->operationsFinancieres);
        $this->assertSame($operation->id, $tresorier->operationsFinancieres->first()->id);
        $this->assertSame($tresorier->id, $operation->utilisateur->id);
        $this->assertSame('1250.50', $operation->fresh()->montant);
        $this->assertSame(TypeOperation::RECETTE, $operation->fresh()->type_operation);

        // Intégrité référentielle ON DELETE RESTRICT (aucune suppression en cascade silencieuse)
        $this->expectException(QueryException::class);
        $tresorier->delete();
    }

    public function test_cannot_create_duplicate_inscription_for_same_utilisateur_and_evenement(): void
    {
        $organisateur = Utilisateur::create([
            'nom' => 'Durand',
            'prenom' => 'Lina',
            'email' => 'secretaire@clubmanager.test',
            'mot_de_passe' => 'SecretairePass123!',
            'role' => Role::SECRETAIRE,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);

        $etudiant1 = Utilisateur::create([
            'nom' => 'Giraud',
            'prenom' => 'Hugo',
            'email' => 'hugo.giraud@univ.test',
            'mot_de_passe' => 'EtudiantPass123!',
            'numero_etudiant' => 'ETU2026030',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);

        $etudiant2 = Utilisateur::create([
            'nom' => 'Faure',
            'prenom' => 'Ines',
            'email' => 'ines.faure@univ.test',
            'mot_de_passe' => 'EtudiantPass123!',
            'numero_etudiant' => 'ETU2026031',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);

        $evenement1 = Evenement::create([
            'titre' => 'Atelier Laravel',
            'description' => 'Introduction aux migrations et Eloquent.',
            'date_evenement' => Carbon::parse('2027-05-10 14:00:00'),
            'lieu' => 'Salle 204',
            'capacite_max' => 30,
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $organisateur->id,
        ]);

        $evenement2 = Evenement::create([
            'titre' => 'Conférence Cybersécurité',
            'description' => 'Bonnes pratiques OWASP.',
            'date_evenement' => Carbon::parse('2027-05-12 16:00:00'),
            'lieu' => 'Salle 101',
            'capacite_max' => 50,
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $organisateur->id,
        ]);

        Inscription::create([
            'utilisateur_id' => $etudiant1->id,
            'evenement_id' => $evenement1->id,
            'statut' => StatutInscription::ACTIVE,
        ]);

        // Un autre étudiant peut s'inscrire au même événement, et le même étudiant à un autre événement
        Inscription::create([
            'utilisateur_id' => $etudiant2->id,
            'evenement_id' => $evenement1->id,
            'statut' => StatutInscription::ACTIVE,
        ]);
        Inscription::create([
            'utilisateur_id' => $etudiant1->id,
            'evenement_id' => $evenement2->id,
            'statut' => StatutInscription::ACTIVE,
        ]);

        $this->assertSame(3, Inscription::count());

        // Doublon (utilisateur_id, evenement_id) interdit par contrainte UNIQUE
        $this->expectException(QueryException::class);

        Inscription::create([
            'utilisateur_id' => $etudiant1->id,
            'evenement_id' => $evenement1->id,
            'statut' => StatutInscription::ANNULEE,
        ]);
    }

    public function test_enum_casts_are_validated_and_reject_invalid_values(): void
    {
        $utilisateur = Utilisateur::create([
            'nom' => 'Lemoine',
            'prenom' => 'Sarah',
            'email' => 'sarah.lemoine@univ.test',
            'mot_de_passe' => 'Password123!',
            'numero_etudiant' => 'ETU2026040',
            'role' => 'ETUDIANT',
            'statut_adhesion' => 'ACTIVE',
        ]);

        $fresh = $utilisateur->fresh();
        $this->assertSame(Role::ETUDIANT, $fresh->role);
        $this->assertSame(StatutAdhesion::ACTIVE, $fresh->statut_adhesion);

        $this->expectException(ValueError::class);
        $fresh->role = 'SUPER_ADMIN';
    }

    public function test_revocation_history_is_preserved_after_reactivating_statut_adhesion(): void
    {
        $dateRevocation = Carbon::parse('2027-01-15 16:45:00');
        $motifRevocation = 'Non-respect répété du règlement intérieur lors des événements.';

        $etudiant = Utilisateur::create([
            'nom' => 'Chevalier',
            'prenom' => 'Youssef',
            'email' => 'youssef.chevalier@univ.test',
            'mot_de_passe' => 'Password123!',
            'numero_etudiant' => 'ETU2026050',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::REVOQUEE,
            'motif_revocation' => $motifRevocation,
            'date_revocation' => $dateRevocation,
        ]);

        // Réactivation de l'adhésion sans effacer l'historique de révocation
        $etudiant->update([
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);

        $freshEtudiant = $etudiant->fresh();

        $this->assertSame(StatutAdhesion::ACTIVE, $freshEtudiant->statut_adhesion);
        $this->assertSame($motifRevocation, $freshEtudiant->motif_revocation);
        $this->assertTrue($dateRevocation->equalTo($freshEtudiant->date_revocation));
    }
}
