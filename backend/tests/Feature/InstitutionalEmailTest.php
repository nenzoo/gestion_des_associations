<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutEvenement;
use App\Enums\TypeOperation;
use App\Models\Annonce;
use App\Models\Evenement;
use App\Models\OperationFinanciere;
use App\Models\Utilisateur;
use App\Notifications\InitialPresidentActivationNotification;
use App\Services\InstitutionalEmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InstitutionalEmailTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(
        Role $role,
        string $personalEmail,
        ?string $numero = null,
        bool $compteActif = true,
        ?string $loginEmailOverride = null,
    ): Utilisateur {
        $institutional = app(InstitutionalEmailService::class)->emailForRole($role);
        $isOfficer = $institutional !== null;

        return Utilisateur::create([
            'nom' => 'Nom'.$role->value,
            'prenom' => 'Prenom',
            'email' => $loginEmailOverride ?? ($isOfficer ? $institutional : $personalEmail),
            'email_personnel' => $isOfficer ? $personalEmail : null,
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => $numero,
            'role' => $role,
            'statut_adhesion' => $role === Role::ADMINISTRATEUR ? null : StatutAdhesion::ACTIVE,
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

    public function test_officers_authenticate_exclusively_with_institutional_emails_and_students_with_personal_email(): void
    {
        $this->createUser(Role::ADMINISTRATEUR, 'admin.perso@uiz.local');
        $this->createUser(Role::PRESIDENT, 'emma.perso@uiz.local', '22510101');
        $this->createUser(Role::SECRETAIRE, 'lea.perso@uiz.local', '22510102');
        $this->createUser(Role::TRESORIER, 'adam.perso@uiz.local', '22510103');
        $this->createUser(Role::ETUDIANT, 'manon.perso@uiz.local', '22510201');

        $officers = [
            ['admin@uiz.ma', 'admin.perso@uiz.local', Role::ADMINISTRATEUR->value],
            ['president@uiz.ma', 'emma.perso@uiz.local', Role::PRESIDENT->value],
            ['secretaire@uiz.ma', 'lea.perso@uiz.local', Role::SECRETAIRE->value],
            ['tresorier@uiz.ma', 'adam.perso@uiz.local', Role::TRESORIER->value],
        ];

        foreach ($officers as [$institutionalEmail, $personalEmail, $expectedRole]) {
            // 1. Pendant son mandat, le responsable NE PEUT PAS se connecter avec son adresse personnelle
            $this->app['auth']->forgetGuards();
            $this->withHeaders($this->spaHeaders())
                ->postJson('/api/login', [
                    'email' => $personalEmail,
                    'password' => 'AgoraLyon2026',
                ])
                ->assertUnauthorized();

            // 2. Connexion réussie avec l'adresse institutionnelle officielle
            $this->withHeaders($this->spaHeaders())
                ->postJson('/api/login', [
                    'email' => $institutionalEmail,
                    'password' => 'AgoraLyon2026',
                ])
                ->assertOk()
                ->assertJsonPath('user.role', $expectedRole)
                ->assertJsonPath('user.email', $institutionalEmail)
                ->assertJsonPath('user.email_personnel', $personalEmail)
                ->assertJsonPath('user.email_institutionnel', $institutionalEmail);

            $this->withHeaders($this->spaHeaders())
                ->getJson('/api/me')
                ->assertOk()
                ->assertJsonPath('user.email', $institutionalEmail)
                ->assertJsonPath('user.email_personnel', $personalEmail)
                ->assertJsonPath('user.email_institutionnel', $institutionalEmail);

            $this->withHeaders($this->spaHeaders())
                ->postJson('/api/logout')
                ->assertOk();
        }

        // 3. L'étudiant se connecte avec son adresse personnelle et n'a aucune adresse institutionnelle
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'manon.perso@uiz.local',
                'password' => 'AgoraLyon2026',
            ])
            ->assertOk()
            ->assertJsonPath('user.role', Role::ETUDIANT->value)
            ->assertJsonPath('user.email', 'manon.perso@uiz.local')
            ->assertJsonPath('user.email_personnel', 'manon.perso@uiz.local')
            ->assertJsonPath('user.email_institutionnel', null);
    }

    public function test_presidency_handover_transfers_president_login_email_restores_former_personal_email_and_preserves_history(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin.perso@uiz.local');
        $formerPresident = $this->createUser(Role::PRESIDENT, 'emma.perso@uiz.local', '22510101');
        $candidate = $this->createUser(Role::ETUDIANT, 'sara.perso@uiz.local', '22510202');

        // Mot de passe différent pour distinguer formellement les deux comptes lors du login
        $formerPresident->update(['mot_de_passe' => 'OldPresidentPass2026']);
        $candidate->update(['mot_de_passe' => 'NewPresidentPass2026']);

        $event = Evenement::create([
            'titre' => 'Conférence ELITE Agadir',
            'description' => 'Créée par l’ancienne présidente.',
            'date_evenement' => now()->addDays(10),
            'lieu' => 'Centre d’Excellence IT',
            'categorie' => 'Conférence',
            'capacite_max' => 80,
            'tarif' => '0.00',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $formerPresident->id,
        ]);

        $formerPresident->forceFill(['remember_token' => 'former-pres-remember'])->save();
        $candidate->forceFill(['remember_token' => 'cand-remember'])->save();
        $initialUserCount = Utilisateur::count();

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/admin/president/changer', [
            'nouveau_president_id' => $candidate->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('ancien_president.id', $formerPresident->id)
            ->assertJsonPath('ancien_president.email', 'emma.perso@uiz.local')
            ->assertJsonPath('ancien_president.email_personnel', 'emma.perso@uiz.local')
            ->assertJsonPath('ancien_president.role', Role::PRESIDENT->value)
            ->assertJsonPath('ancien_president.compte_actif', false)
            ->assertJsonPath('ancien_president.est_ancien_president', true)
            ->assertJsonPath('ancien_president.email_institutionnel', null)
            ->assertJsonPath('nouveau_president.id', $candidate->id)
            ->assertJsonPath('nouveau_president.email', 'president@uiz.ma')
            ->assertJsonPath('nouveau_president.email_personnel', 'sara.perso@uiz.local')
            ->assertJsonPath('nouveau_president.role', Role::PRESIDENT->value)
            ->assertJsonPath('nouveau_president.compte_actif', true)
            ->assertJsonPath('nouveau_president.email_institutionnel', 'president@uiz.ma');

        // Aucun compte créé ni supprimé, historique conservé, tokens purgés
        $this->assertSame($initialUserCount, Utilisateur::count());
        $this->assertSame($formerPresident->id, $event->fresh()->utilisateur_id);
        $this->assertNull($formerPresident->fresh()->remember_token);
        $this->assertNull($candidate->fresh()->remember_token);
        $this->assertSame(1, Utilisateur::where('email', 'president@uiz.ma')->count());

        // L'ancienne présidente NE PEUT PLUS se connecter avec president@uiz.ma (401 car mot de passe ≠ nouveau titulaire)
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'president@uiz.ma',
                'password' => 'OldPresidentPass2026',
            ])
            ->assertUnauthorized();

        // L'ancienne présidente ne peut pas non plus se connecter sur son compte historique désactivé (403 ACCOUNT_DISABLED)
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'emma.perso@uiz.local',
                'password' => 'OldPresidentPass2026',
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_DISABLED');

        // La nouvelle présidente NE PEUT PLUS se connecter avec son adresse personnelle pendant son mandat
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'sara.perso@uiz.local',
                'password' => 'NewPresidentPass2026',
            ])
            ->assertUnauthorized();

        // La nouvelle présidente se connecte désormais avec president@uiz.ma
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'president@uiz.ma',
                'password' => 'NewPresidentPass2026',
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $candidate->id)
            ->assertJsonPath('user.role', Role::PRESIDENT->value)
            ->assertJsonPath('user.email', 'president@uiz.ma')
            ->assertJsonPath('user.email_personnel', 'sara.perso@uiz.local');
    }

    public function test_replacing_secretary_and_treasurer_swaps_login_emails_restores_personal_accounts_and_preserves_history(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'emma.perso@uiz.local', '22510101');
        $oldSec = $this->createUser(Role::SECRETAIRE, 'lea.perso@uiz.local', '22510102');
        $oldTreas = $this->createUser(Role::TRESORIER, 'adam.perso@uiz.local', '22510103');
        $studentA = $this->createUser(Role::ETUDIANT, 'youssef.perso@uiz.local', '22510203');
        $studentB = $this->createUser(Role::ETUDIANT, 'salma.perso@uiz.local', '22510204');

        $oldSec->update(['mot_de_passe' => 'OldSecPass2026']);
        $oldTreas->update(['mot_de_passe' => 'OldTreasPass2026']);
        $studentA->update(['mot_de_passe' => 'NewSecPass2026']);
        $studentB->update(['mot_de_passe' => 'NewTreasPass2026']);

        $annonce = Annonce::create([
            'titre' => 'Annonce Secrétaire sortant',
            'categorie' => 'Vie associative',
            'contenu' => 'Contenu historique conservé.',
            'date_publication' => now()->subDay(),
            'utilisateur_id' => $oldSec->id,
        ]);

        $operation = OperationFinanciere::create([
            'description' => 'Subvention historique',
            'categorie' => 'Subventions',
            'montant' => '250.00',
            'date_operation' => '2026-11-15',
            'type_operation' => TypeOperation::RECETTE,
            'utilisateur_id' => $oldTreas->id,
        ]);

        $initialUserCount = Utilisateur::count();

        Sanctum::actingAs($president);

        // 1. Remplacement du Secrétaire
        $this->postJson('/api/bureau/nommer', [
            'role' => Role::SECRETAIRE->value,
            'utilisateur_id' => $studentA->id,
        ])
            ->assertOk()
            ->assertJsonPath('ancien_titulaire.id', $oldSec->id)
            ->assertJsonPath('ancien_titulaire.email', 'lea.perso@uiz.local')
            ->assertJsonPath('ancien_titulaire.email_personnel', 'lea.perso@uiz.local')
            ->assertJsonPath('ancien_titulaire.role', Role::ETUDIANT->value)
            ->assertJsonPath('ancien_titulaire.email_institutionnel', null)
            ->assertJsonPath('nouveau_titulaire.id', $studentA->id)
            ->assertJsonPath('nouveau_titulaire.email', 'secretaire@uiz.ma')
            ->assertJsonPath('nouveau_titulaire.email_personnel', 'youssef.perso@uiz.local')
            ->assertJsonPath('nouveau_titulaire.role', Role::SECRETAIRE->value)
            ->assertJsonPath('nouveau_titulaire.email_institutionnel', 'secretaire@uiz.ma');

        // 2. Remplacement du Trésorier
        $this->postJson('/api/bureau/nommer', [
            'role' => Role::TRESORIER->value,
            'utilisateur_id' => $studentB->id,
        ])
            ->assertOk()
            ->assertJsonPath('ancien_titulaire.id', $oldTreas->id)
            ->assertJsonPath('ancien_titulaire.email', 'adam.perso@uiz.local')
            ->assertJsonPath('ancien_titulaire.email_personnel', 'adam.perso@uiz.local')
            ->assertJsonPath('ancien_titulaire.role', Role::ETUDIANT->value)
            ->assertJsonPath('ancien_titulaire.email_institutionnel', null)
            ->assertJsonPath('nouveau_titulaire.id', $studentB->id)
            ->assertJsonPath('nouveau_titulaire.email', 'tresorier@uiz.ma')
            ->assertJsonPath('nouveau_titulaire.email_personnel', 'salma.perso@uiz.local')
            ->assertJsonPath('nouveau_titulaire.role', Role::TRESORIER->value)
            ->assertJsonPath('nouveau_titulaire.email_institutionnel', 'tresorier@uiz.ma');

        // Unicité & préservation intégrale des comptes et historiques
        $this->assertSame($initialUserCount, Utilisateur::count());
        $this->assertNull($oldSec->fresh()->email_personnel);
        $this->assertNull($oldTreas->fresh()->email_personnel);
        $this->assertSame($oldSec->id, $annonce->fresh()->utilisateur_id);
        $this->assertSame($oldTreas->id, $operation->fresh()->utilisateur_id);
        $this->assertSame(1, Utilisateur::where('email', 'secretaire@uiz.ma')->count());
        $this->assertSame(1, Utilisateur::where('email', 'tresorier@uiz.ma')->count());

        // Ancien secrétaire : bloqué sur secretaire@uiz.ma, reconnecté en ETUDIANT via lea.perso@uiz.local
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', ['email' => 'secretaire@uiz.ma', 'password' => 'OldSecPass2026'])
            ->assertUnauthorized();

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', ['email' => 'lea.perso@uiz.local', 'password' => 'OldSecPass2026'])
            ->assertOk()
            ->assertJsonPath('user.id', $oldSec->id)
            ->assertJsonPath('user.role', Role::ETUDIANT->value)
            ->assertJsonPath('user.email', 'lea.perso@uiz.local');

        $this->withHeaders($this->spaHeaders())->postJson('/api/logout')->assertOk();

        // Nouveau secrétaire : bloqué sur son adresse personnelle, connecté via secretaire@uiz.ma
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', ['email' => 'youssef.perso@uiz.local', 'password' => 'NewSecPass2026'])
            ->assertUnauthorized();

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', ['email' => 'secretaire@uiz.ma', 'password' => 'NewSecPass2026'])
            ->assertOk()
            ->assertJsonPath('user.id', $studentA->id)
            ->assertJsonPath('user.role', Role::SECRETAIRE->value);

        $this->withHeaders($this->spaHeaders())->postJson('/api/logout')->assertOk();

        // Ancien trésorier : bloqué sur tresorier@uiz.ma, reconnecté en ETUDIANT via adam.perso@uiz.local
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', ['email' => 'tresorier@uiz.ma', 'password' => 'OldTreasPass2026'])
            ->assertUnauthorized();

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', ['email' => 'adam.perso@uiz.local', 'password' => 'OldTreasPass2026'])
            ->assertOk()
            ->assertJsonPath('user.id', $oldTreas->id)
            ->assertJsonPath('user.role', Role::ETUDIANT->value);

        $this->withHeaders($this->spaHeaders())->postJson('/api/logout')->assertOk();

        // Nouveau trésorier : bloqué sur son adresse personnelle, connecté via tresorier@uiz.ma
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', ['email' => 'salma.perso@uiz.local', 'password' => 'NewTreasPass2026'])
            ->assertUnauthorized();

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', ['email' => 'tresorier@uiz.ma', 'password' => 'NewTreasPass2026'])
            ->assertOk()
            ->assertJsonPath('user.id', $studentB->id)
            ->assertJsonPath('user.role', Role::TRESORIER->value);
    }

    public function test_initial_president_activation_routes_mail_to_personal_inbox_protects_reserved_emails_and_public_contacts(): void
    {
        Notification::fake();

        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin.secret@uiz.local');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea.secret@uiz.local', '22510102');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam.secret@uiz.local', '22510103');

        // 1. Les adresses institutionnelles réservées sont refusées en demande d'adhésion publique
        foreach (app(InstitutionalEmailService::class)->reservedInstitutionalEmails() as $reservedEmail) {
            $this->postJson('/api/demandes-adhesion', [
                'nom' => 'Test',
                'prenom' => 'Reserve',
                'email' => $reservedEmail,
                'numero_etudiant' => '22900001',
            ])->assertUnprocessable()
                ->assertJsonPath('code', 'RESERVED_INSTITUTIONAL_EMAIL');
        }

        // L'adresse personnelle d'un responsable actif ne peut pas non plus créer de doublon
        $this->postJson('/api/demandes-adhesion', [
            'nom' => 'Moreau',
            'prenom' => 'Lea',
            'email' => 'lea.secret@uiz.local',
            'numero_etudiant' => '22900002',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'ALREADY_ACTIVE_MEMBER');

        Sanctum::actingAs($admin);

        // 2. La création initiale de la Présidente refuse une adresse @uiz.ma réservée en tant qu'adresse personnelle
        $this->postJson('/api/admin/president-initial', [
            'nom' => 'Idrissi',
            'prenom' => 'Nadia',
            'email' => 'president@uiz.ma',
            'numero_etudiant' => '22510999',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'RESERVED_INSTITUTIONAL_EMAIL');

        // 3. Création initiale valide -> email de connexion = president@uiz.ma, email_personnel = nadia.idrissi@uiz.local
        $created = $this->postJson('/api/admin/president-initial', [
            'nom' => 'Idrissi',
            'prenom' => 'Nadia',
            'email' => 'nadia.idrissi@uiz.local',
            'numero_etudiant' => '22510999',
        ])->assertCreated();

        $created->assertJsonPath('president.email', 'president@uiz.ma')
            ->assertJsonPath('president.email_personnel', 'nadia.idrissi@uiz.local')
            ->assertJsonPath('president.email_institutionnel', 'president@uiz.ma');

        $president = Utilisateur::where('email', 'president@uiz.ma')->firstOrFail();
        $this->assertSame('nadia.idrissi@uiz.local', $president->routeNotificationForMail());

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

        // 4. Activation du mot de passe (fonctionne via le lien reçu)
        $this->postJson('/api/activation-mot-de-passe', [
            'email' => 'president@uiz.ma',
            'token' => $capturedToken,
            'password' => 'EliteAgadir2026',
            'password_confirmation' => 'EliteAgadir2026',
        ])->assertOk();

        // 5. Connexion refusée avec l'adresse personnelle, autorisée avec president@uiz.ma
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'nadia.idrissi@uiz.local',
                'password' => 'EliteAgadir2026',
            ])
            ->assertUnauthorized();

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'president@uiz.ma',
                'password' => 'EliteAgadir2026',
            ])
            ->assertOk()
            ->assertJsonPath('user.email', 'president@uiz.ma')
            ->assertJsonPath('user.email_personnel', 'nadia.idrissi@uiz.local')
            ->assertJsonPath('user.email_institutionnel', 'president@uiz.ma');

        // 6. Désactivation temporaire du Trésorier -> bloqué en login et absent des contacts publics
        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/acces/{$tresorier->id}/desactiver")
            ->assertOk()
            ->assertJsonPath('compte.email', 'tresorier@uiz.ma')
            ->assertJsonPath('compte.email_institutionnel', null);

        $publicResp = $this->getJson('/api/contacts-institutionnels')->assertOk();
        $publicEmails = collect($publicResp->json('contacts'))->pluck('email_institutionnel')->all();

        $this->assertContains('president@uiz.ma', $publicEmails);
        $this->assertContains('secretaire@uiz.ma', $publicEmails);
        $this->assertContains('admin@uiz.ma', $publicEmails);
        $this->assertNotContains('tresorier@uiz.ma', $publicEmails);

        // Aucune adresse personnelle n'est jamais exposée publiquement
        $rawJson = (string) $publicResp->getContent();
        $this->assertStringNotContainsString('admin.secret@uiz.local', $rawJson);
        $this->assertStringNotContainsString('nadia.idrissi@uiz.local', $rawJson);
        $this->assertStringNotContainsString('lea.secret@uiz.local', $rawJson);
        $this->assertStringNotContainsString('adam.secret@uiz.local', $rawJson);

        // 7. Réactivation du Trésorier -> retrouve tresorier@uiz.ma
        $this->postJson("/api/admin/acces/{$tresorier->id}/reactiver")
            ->assertOk()
            ->assertJsonPath('compte.email_institutionnel', 'tresorier@uiz.ma');

        $this->assertSame('secretaire@uiz.ma', $secretaire->fresh()->institutionalEmail());
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', 'president@uiz.ma')->count());
    }
}
