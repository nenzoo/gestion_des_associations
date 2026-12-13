<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Models\Utilisateur;
use App\Notifications\InitialPresidentActivationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InstitutionalEmailTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(
        Role $role,
        string $email,
        ?string $numero = null,
        bool $compteActif = true,
    ): Utilisateur {
        return Utilisateur::create([
            'nom' => 'Nom'.$role->value,
            'prenom' => 'Prenom',
            'email' => $email,
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => $numero,
            'role' => $role,
            'statut_adhesion' => $role === Role::ADMINISTRATEUR ? null : StatutAdhesion::ACTIVE,
            'compte_actif' => $compteActif,
        ]);
    }

    public function test_officers_login_with_personal_email_and_receive_matching_institutional_email_while_students_get_null(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin.perso@uiz.local');
        $president = $this->createUser(Role::PRESIDENT, 'emma.perso@uiz.local', '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea.perso@uiz.local', '22510102');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam.perso@uiz.local', '22510103');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon.perso@uiz.local', '22510201');

        $expectedByUser = [
            [$admin, 'admin.perso@uiz.local', 'admin@uiz.ma'],
            [$president, 'emma.perso@uiz.local', 'president@uiz.ma'],
            [$secretaire, 'lea.perso@uiz.local', 'secretaire@uiz.ma'],
            [$tresorier, 'adam.perso@uiz.local', 'tresorier@uiz.ma'],
            [$etudiant, 'manon.perso@uiz.local', null],
        ];

        foreach ($expectedByUser as [$user, $personalEmail, $institutionalEmail]) {
            Sanctum::actingAs($user);

            $this->getJson('/api/me')
                ->assertOk()
                ->assertJsonPath('user.email', $personalEmail)
                ->assertJsonPath('user.email_institutionnel', $institutionalEmail);
        }

        // Vérifier que le login fonctionne avec l'adresse personnelle et NON avec l'adresse institutionnelle
        $this->withSession([])
            ->postJson('/api/login', [
                'email' => 'president@uiz.ma',
                'password' => 'AgoraLyon2026',
            ])
            ->assertStatus(401);

        $this->withSession([])
            ->postJson('/api/login', [
                'email' => 'emma.perso@uiz.local',
                'password' => 'AgoraLyon2026',
            ])
            ->assertOk()
            ->assertJsonPath('user.email', 'emma.perso@uiz.local')
            ->assertJsonPath('user.email_institutionnel', 'president@uiz.ma');
    }

    public function test_presidency_handover_transfers_president_institutional_email_dynamically_and_strips_former_president(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin.perso@uiz.local');
        $formerPresident = $this->createUser(Role::PRESIDENT, 'emma.perso@uiz.local', '22510101');
        $candidate = $this->createUser(Role::ETUDIANT, 'sara.perso@uiz.local', '22510202');

        $this->assertSame('president@uiz.ma', $formerPresident->institutionalEmail());
        $this->assertNull($candidate->institutionalEmail());

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/admin/president/changer', [
            'nouveau_president_id' => $candidate->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('ancien_president.id', $formerPresident->id)
            ->assertJsonPath('ancien_president.email', 'emma.perso@uiz.local')
            ->assertJsonPath('ancien_president.role', Role::PRESIDENT->value)
            ->assertJsonPath('ancien_president.est_ancien_president', true)
            ->assertJsonPath('ancien_president.email_institutionnel', null)
            ->assertJsonPath('nouveau_president.id', $candidate->id)
            ->assertJsonPath('nouveau_president.email', 'sara.perso@uiz.local')
            ->assertJsonPath('nouveau_president.role', Role::PRESIDENT->value)
            ->assertJsonPath('nouveau_president.email_institutionnel', 'president@uiz.ma');

        // Relecture fraîche depuis la base
        $this->assertNull($formerPresident->fresh()->institutionalEmail());
        $this->assertSame('emma.perso@uiz.local', $formerPresident->fresh()->email);
        $this->assertSame('president@uiz.ma', $candidate->fresh()->institutionalEmail());
        $this->assertSame('sara.perso@uiz.local', $candidate->fresh()->email);

        // Vérifier GET /api/admin/president-initial et GET /api/admin/acces
        $this->getJson('/api/admin/president-initial')
            ->assertOk()
            ->assertJsonPath('president.id', $candidate->id)
            ->assertJsonPath('president.email', 'sara.perso@uiz.local')
            ->assertJsonPath('president.email_institutionnel', 'president@uiz.ma');

        $accessResponse = $this->getJson('/api/admin/acces')->assertOk();
        $comptes = collect($accessResponse->json('comptes'));
        $formerEntry = $comptes->firstWhere('id', $formerPresident->id);
        $newEntry = $comptes->firstWhere('id', $candidate->id);

        $this->assertNull($formerEntry['email_institutionnel']);
        $this->assertSame('president@uiz.ma', $newEntry['email_institutionnel']);
    }

    public function test_replacing_secretary_and_treasurer_transfers_institutional_emails_and_preserves_personal_accounts(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma.perso@uiz.local', '22510101');
        $oldSec = $this->createUser(Role::SECRETAIRE, 'lea.perso@uiz.local', '22510102');
        $oldTreas = $this->createUser(Role::TRESORIER, 'adam.perso@uiz.local', '22510103');
        $studentA = $this->createUser(Role::ETUDIANT, 'youssef.perso@uiz.local', '22510203');
        $studentB = $this->createUser(Role::ETUDIANT, 'salma.perso@uiz.local', '22510204');

        Sanctum::actingAs($president);

        // Remplacement du Secrétaire
        $this->postJson('/api/bureau/nommer', [
            'role' => Role::SECRETAIRE->value,
            'utilisateur_id' => $studentA->id,
        ])
            ->assertOk()
            ->assertJsonPath('ancien_titulaire.id', $oldSec->id)
            ->assertJsonPath('ancien_titulaire.email', 'lea.perso@uiz.local')
            ->assertJsonPath('ancien_titulaire.role', Role::ETUDIANT->value)
            ->assertJsonPath('ancien_titulaire.email_institutionnel', null)
            ->assertJsonPath('nouveau_titulaire.id', $studentA->id)
            ->assertJsonPath('nouveau_titulaire.email', 'youssef.perso@uiz.local')
            ->assertJsonPath('nouveau_titulaire.role', Role::SECRETAIRE->value)
            ->assertJsonPath('nouveau_titulaire.email_institutionnel', 'secretaire@uiz.ma');

        // Remplacement du Trésorier
        $this->postJson('/api/bureau/nommer', [
            'role' => Role::TRESORIER->value,
            'utilisateur_id' => $studentB->id,
        ])
            ->assertOk()
            ->assertJsonPath('ancien_titulaire.id', $oldTreas->id)
            ->assertJsonPath('ancien_titulaire.email', 'adam.perso@uiz.local')
            ->assertJsonPath('ancien_titulaire.role', Role::ETUDIANT->value)
            ->assertJsonPath('ancien_titulaire.email_institutionnel', null)
            ->assertJsonPath('nouveau_titulaire.id', $studentB->id)
            ->assertJsonPath('nouveau_titulaire.email', 'salma.perso@uiz.local')
            ->assertJsonPath('nouveau_titulaire.role', Role::TRESORIER->value)
            ->assertJsonPath('nouveau_titulaire.email_institutionnel', 'tresorier@uiz.ma');

        // Vérifier GET /api/bureau expose les nouveaux titulaires et adresses officielles
        $this->getJson('/api/bureau')
            ->assertOk()
            ->assertJsonPath('secretaire.id', $studentA->id)
            ->assertJsonPath('secretaire.email_institutionnel', 'secretaire@uiz.ma')
            ->assertJsonPath('tresorier.id', $studentB->id)
            ->assertJsonPath('tresorier.email_institutionnel', 'tresorier@uiz.ma')
            ->assertJsonPath('adresses_institutionnelles.SECRETAIRE', 'secretaire@uiz.ma')
            ->assertJsonPath('adresses_institutionnelles.TRESORIER', 'tresorier@uiz.ma');
    }

    public function test_initial_president_activation_uses_personal_email_and_public_contacts_never_expose_personal_emails(): void
    {
        Notification::fake();

        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin.secret@uiz.local');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea.secret@uiz.local', '22510102');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam.secret@uiz.local', '22510103');

        Sanctum::actingAs($admin);

        // Création de la Présidente initiale avec adresse personnelle
        $created = $this->postJson('/api/admin/president-initial', [
            'nom' => 'Idrissi',
            'prenom' => 'Nadia',
            'email' => 'nadia.idrissi@uiz.local',
            'numero_etudiant' => '22510999',
        ])->assertCreated();

        $created->assertJsonPath('president.email', 'nadia.idrissi@uiz.local')
            ->assertJsonPath('president.email_institutionnel', 'president@uiz.ma');

        $president = Utilisateur::where('email', 'nadia.idrissi@uiz.local')->firstOrFail();

        $capturedToken = null;
        Notification::assertSentTo(
            $president,
            InitialPresidentActivationNotification::class,
            function (InitialPresidentActivationNotification $notification) use ($president, &$capturedToken): bool {
                $mail = $notification->toMail($president);
                $query = (string) parse_url((string) $mail->actionUrl, PHP_URL_QUERY);
                parse_str($query, $params);
                $capturedToken = $params['token'] ?? null;

                return true;
            }
        );

        $this->assertNotNull($capturedToken);

        // Activation via l'adresse personnelle
        $this->postJson('/api/activation-mot-de-passe', [
            'email' => 'nadia.idrissi@uiz.local',
            'token' => $capturedToken,
            'password' => 'EliteAgadir2026',
            'password_confirmation' => 'EliteAgadir2026',
        ])->assertOk();

        // Connexion avec l'adresse personnelle et le nouveau mot de passe
        $this->withSession([])
            ->postJson('/api/login', [
                'email' => 'nadia.idrissi@uiz.local',
                'password' => 'EliteAgadir2026',
            ])
            ->assertOk()
            ->assertJsonPath('user.email', 'nadia.idrissi@uiz.local')
            ->assertJsonPath('user.email_institutionnel', 'president@uiz.ma');

        // Désactivation temporaire du Trésorier -> perd son adresse institutionnelle pendant la désactivation
        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/acces/{$tresorier->id}/desactiver")
            ->assertOk()
            ->assertJsonPath('compte.email_institutionnel', null);

        // Contacts publics : uniquement les postes actifs occupés, JAMAIS d'adresse personnelle
        $publicResp = $this->getJson('/api/contacts-institutionnels')->assertOk();
        $contacts = collect($publicResp->json('contacts'));
        $publicEmails = $contacts->pluck('email_institutionnel')->all();

        $this->assertContains('president@uiz.ma', $publicEmails);
        $this->assertContains('secretaire@uiz.ma', $publicEmails);
        $this->assertContains('admin@uiz.ma', $publicEmails);
        $this->assertNotContains('tresorier@uiz.ma', $publicEmails);

        $rawJson = $publicResp->getContent();
        $this->assertStringNotContainsString('admin.secret@uiz.local', (string) $rawJson);
        $this->assertStringNotContainsString('nadia.idrissi@uiz.local', (string) $rawJson);
        $this->assertStringNotContainsString('lea.secret@uiz.local', (string) $rawJson);
        $this->assertStringNotContainsString('adam.secret@uiz.local', (string) $rawJson);

        // Réactivation du Trésorier -> retrouve tresorier@uiz.ma
        $this->postJson("/api/admin/acces/{$tresorier->id}/reactiver")
            ->assertOk()
            ->assertJsonPath('compte.email_institutionnel', 'tresorier@uiz.ma');

        $this->assertSame('secretaire@uiz.ma', $secretaire->fresh()->institutionalEmail());
    }
}
