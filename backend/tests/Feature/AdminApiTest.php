<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Models\Utilisateur;
use App\Notifications\InitialPresidentActivationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminApiTest extends TestCase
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

    public function test_admin_endpoints_enforce_strict_role_authorization(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510240');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', '22510851');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', '22610482');

        $payload = [
            'nom' => 'Martin',
            'prenom' => 'Emma',
            'email' => 'nouvelle.pres@univ-lyon2.fr',
        ];

        // Visiteur non authentifié -> 401
        $this->getJson('/api/admin/president-initial')->assertUnauthorized();
        $this->postJson('/api/admin/president-initial', $payload)->assertUnauthorized();
        $this->getJson('/api/admin/acces')->assertUnauthorized();
        $this->postJson("/api/admin/acces/{$secretaire->id}/desactiver")->assertUnauthorized();
        $this->postJson("/api/admin/acces/{$secretaire->id}/reactiver")->assertUnauthorized();

        // Tous les autres rôles -> 403 FORBIDDEN_ROLE
        foreach ([$president, $secretaire, $tresorier, $etudiant] as $nonAdmin) {
            Sanctum::actingAs($nonAdmin);
            $this->getJson('/api/admin/president-initial')
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->postJson('/api/admin/president-initial', $payload)
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->getJson('/api/admin/acces')
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->postJson("/api/admin/acces/{$secretaire->id}/desactiver")
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
            $this->postJson("/api/admin/acces/{$secretaire->id}/reactiver")
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        }

        // Administrateur -> 200
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/president-initial')
            ->assertOk()
            ->assertJsonPath('initialized', true)
            ->assertJsonPath('president.id', $president->id);

        $this->getJson('/api/admin/acces')
            ->assertOk()
            ->assertJsonCount(3, 'comptes')
            ->assertJsonPath('counts.active', 3)
            ->assertJsonPath('counts.disabled', 0)
            ->assertJsonMissing(['email' => $admin->email])
            ->assertJsonMissing(['email' => $etudiant->email]);
    }

    public function test_initial_president_creation_notification_hashed_token_activation_login_and_uniqueness(): void
    {
        Notification::fake();

        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        Sanctum::actingAs($admin);

        // Avant initialisation
        $this->getJson('/api/admin/president-initial')
            ->assertOk()
            ->assertJsonPath('initialized', false)
            ->assertJsonPath('en_attente_activation', false)
            ->assertJsonPath('president', null);

        // Création initiale
        $createResponse = $this->postJson('/api/admin/president-initial', [
            'nom' => 'Martin',
            'prenom' => 'Emma',
            'email' => 'Emma.Martin@univ-lyon2.fr',
            'telephone' => '06 12 34 56 78',
            'numero_etudiant' => '22510101',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('initialized', true)
            ->assertJsonPath('en_attente_activation', true)
            ->assertJsonPath('president.email', 'president@uiz.ma')
            ->assertJsonPath('president.email_personnel', 'emma.martin@univ-lyon2.fr')
            ->assertJsonPath('president.email_institutionnel', 'president@uiz.ma')
            ->assertJsonPath('president.role', 'PRESIDENT')
            ->assertJsonPath('president.statut_adhesion', 'ACTIVE')
            ->assertJsonPath('president.compte_actif', true)
            ->assertJsonPath('president.demande_adhesion_id', null)
            ->assertJsonMissingPath('token')
            ->assertJsonMissingPath('activation_token')
            ->assertJsonMissingPath('president.mot_de_passe')
            ->assertJsonMissingPath('president.remember_token');

        $president = Utilisateur::where('email', 'president@uiz.ma')->firstOrFail();
        $this->assertSame('emma.martin@univ-lyon2.fr', $president->email_personnel);
        $this->assertSame('emma.martin@univ-lyon2.fr', $president->routeNotificationForMail());

        // Notification dédiée envoyée vers la boîte personnelle avec lien /activer-compte et sans mention de demande d'adhésion
        $plainToken = null;
        Notification::assertSentTo(
            $president,
            InitialPresidentActivationNotification::class,
            function (InitialPresidentActivationNotification $notification) use ($president, &$plainToken): bool {
                $mail = $notification->toMail($president);
                $renderedLines = implode(' ', $mail->introLines);

                $this->assertStringContainsString('administration', mb_strtolower($renderedLines));
                $this->assertStringContainsString('president@uiz.ma', mb_strtolower($renderedLines));
                $this->assertStringNotContainsString('demande d’adhésion', mb_strtolower($renderedLines));
                $this->assertStringContainsString('/activer-compte?', (string) $mail->actionUrl);

                $query = [];
                parse_str((string) parse_url((string) $mail->actionUrl, PHP_URL_QUERY), $query);
                $plainToken = $query['token'] ?? null;

                return is_string($plainToken) && $plainToken !== '';
            }
        );

        $this->assertNotNull($plainToken);
        $this->assertStringNotContainsString($plainToken, (string) $createResponse->getContent());

        // Token stocké sous forme hachée dans password_reset_tokens (indexé par l'email de connexion president@uiz.ma)
        $tokenRow = DB::table('password_reset_tokens')
            ->where('email', 'president@uiz.ma')
            ->first();
        $this->assertNotNull($tokenRow);
        $this->assertNotSame($plainToken, $tokenRow->token);
        $this->assertTrue(Hash::check($plainToken, $tokenRow->token));

        // Deuxième création refusée -> 409 PRESIDENT_ALREADY_EXISTS
        $this->postJson('/api/admin/president-initial', [
            'nom' => 'Durand',
            'prenom' => 'Julie',
            'email' => 'julie.durand@univ-lyon2.fr',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'PRESIDENT_ALREADY_EXISTS');

        $this->assertSame(1, Utilisateur::where('role', Role::PRESIDENT)->count());

        // Activation effective du compte via /api/activation-mot-de-passe
        $this->postJson('/api/activation-mot-de-passe', [
            'email' => 'president@uiz.ma',
            'token' => $plainToken,
            'password' => 'PresidentLyon2026!',
            'password_confirmation' => 'PresidentLyon2026!',
        ])->assertOk();

        // Après activation, en_attente_activation passe à false
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/president-initial')
            ->assertOk()
            ->assertJsonPath('initialized', true)
            ->assertJsonPath('en_attente_activation', false);

        // Login refusé avec l'adresse personnelle pendant le mandat
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'emma.martin@univ-lyon2.fr',
                'password' => 'PresidentLyon2026!',
            ])
            ->assertUnauthorized();

        // Login de la Présidente après activation avec son identifiant institutionnel president@uiz.ma
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'president@uiz.ma',
                'password' => 'PresidentLyon2026!',
            ])
            ->assertOk()
            ->assertJsonPath('user.role', 'PRESIDENT')
            ->assertJsonPath('user.email', 'president@uiz.ma')
            ->assertJsonPath('user.email_personnel', 'emma.martin@univ-lyon2.fr')
            ->assertJsonPath('user.compte_actif', true);

        $this->withHeaders($this->spaHeaders())
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'president@uiz.ma')
            ->assertJsonPath('user.email_personnel', 'emma.martin@univ-lyon2.fr');
    }

    public function test_admin_cannot_create_etudiant_or_another_administrateur(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        Sanctum::actingAs($admin);

        foreach (['ETUDIANT', 'ADMINISTRATEUR', 'SECRETAIRE', 'TRESORIER'] as $forbiddenRole) {
            $this->postJson('/api/admin/president-initial', [
                'nom' => 'Test',
                'prenom' => 'Interdit',
                'email' => strtolower($forbiddenRole).'@univ-lyon2.fr',
                'role' => $forbiddenRole,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['role']);
        }

        $this->assertSame(0, Utilisateur::where('role', Role::ETUDIANT)->count());
        $this->assertSame(1, Utilisateur::where('role', Role::ADMINISTRATEUR)->count());
    }

    public function test_admin_can_deactivate_and_reactivate_each_board_role_blocking_active_sessions_immediately(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510240');
        $tresorier = $this->createUser(Role::TRESORIER, 'adam@univ-lyon2.fr', '22510851');

        // Préserver un éventuel historique de révocation existant
        $secretaire->forceFill([
            'motif_revocation' => 'Historique antérieur conservé.',
            'date_revocation' => now()->subMonths(2),
        ])->save();
        $savedMotif = $secretaire->motif_revocation;
        $savedDate = $secretaire->date_revocation?->toIso8601String();

        foreach ([$president, $secretaire, $tresorier] as $boardMember) {
            // 1. Le membre du bureau se connecte avec session SPA active
            $this->withHeaders($this->spaHeaders())
                ->postJson('/api/login', [
                    'email' => $boardMember->email,
                    'password' => 'AgoraLyon2026',
                    'remember' => true,
                ])
                ->assertOk();

            $this->withHeaders($this->spaHeaders())
                ->getJson('/api/me')
                ->assertOk();

            // 2. L'administrateur désactive le compte
            Sanctum::actingAs($admin);
            $this->postJson("/api/admin/acces/{$boardMember->id}/desactiver")
                ->assertOk()
                ->assertJsonPath('compte.id', $boardMember->id)
                ->assertJsonPath('compte.role', $boardMember->role->value)
                ->assertJsonPath('compte.compte_actif', false)
                ->assertJsonPath('compte.statut_adhesion', 'ACTIVE');

            // Double désactivation -> 409 ALREADY_DISABLED
            $this->postJson("/api/admin/acces/{$boardMember->id}/desactiver")
                ->assertStatus(409)
                ->assertJsonPath('code', 'ALREADY_DISABLED');

            $freshDisabled = $boardMember->fresh();
            $this->assertFalse($freshDisabled->isAccountActive());
            $this->assertSame(StatutAdhesion::ACTIVE, $freshDisabled->statut_adhesion);
            $this->assertNull($freshDisabled->remember_token);

            // 3. Une session encore ouverte pour ce compte est immédiatement bloquée par EnsureUserIsActive
            Sanctum::actingAs($boardMember);
            $this->getJson('/api/me')
                ->assertForbidden()
                ->assertJsonPath('code', 'ACCOUNT_DISABLED');

            // 4. Nouvelle tentative de login refusée -> 403 ACCOUNT_DISABLED
            $this->app['auth']->forgetGuards();
            $this->withHeaders($this->spaHeaders())
                ->postJson('/api/login', [
                    'email' => $boardMember->email,
                    'password' => 'AgoraLyon2026',
                ])
                ->assertForbidden()
                ->assertJsonPath('code', 'ACCOUNT_DISABLED');

            // 5. Réactivation par l'administrateur
            Sanctum::actingAs($admin);
            $this->postJson("/api/admin/acces/{$boardMember->id}/reactiver")
                ->assertOk()
                ->assertJsonPath('compte.id', $boardMember->id)
                ->assertJsonPath('compte.role', $boardMember->role->value)
                ->assertJsonPath('compte.compte_actif', true)
                ->assertJsonPath('compte.statut_adhesion', 'ACTIVE');

            // Double réactivation -> 409 ALREADY_ACTIVE
            $this->postJson("/api/admin/acces/{$boardMember->id}/reactiver")
                ->assertStatus(409)
                ->assertJsonPath('code', 'ALREADY_ACTIVE');

            // 6. Retour d'accès effectif après réactivation
            $this->app['auth']->forgetGuards();
            $this->withHeaders($this->spaHeaders())
                ->postJson('/api/login', [
                    'email' => $boardMember->email,
                    'password' => 'AgoraLyon2026',
                ])
                ->assertOk()
                ->assertJsonPath('user.role', $boardMember->role->value);
        }

        // L'historique de révocation éventuel sur la secrétaire est resté intact
        $freshSec = $secretaire->fresh();
        $this->assertSame($savedMotif, $freshSec->motif_revocation);
        $this->assertSame($savedDate, $freshSec->date_revocation?->toIso8601String());
    }

    public function test_admin_cannot_deactivate_or_reactivate_administrateur_or_etudiant(): void
    {
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr');
        $otherAdmin = $this->createUser(Role::ADMINISTRATEUR, 'admin2@clubmanager.fr');
        $etudiant = $this->createUser(Role::ETUDIANT, 'manon@univ-lyon2.fr', '22610482');

        Sanctum::actingAs($admin);

        foreach ([$admin, $otherAdmin, $etudiant] as $protectedTarget) {
            $this->postJson("/api/admin/acces/{$protectedTarget->id}/desactiver")
                ->assertForbidden()
                ->assertJsonPath('code', 'TARGET_ROLE_NOT_ALLOWED');

            $this->postJson("/api/admin/acces/{$protectedTarget->id}/reactiver")
                ->assertForbidden()
                ->assertJsonPath('code', 'TARGET_ROLE_NOT_ALLOWED');
        }

        $this->assertTrue($admin->fresh()->isAccountActive());
        $this->assertTrue($otherAdmin->fresh()->isAccountActive());
        $this->assertTrue($etudiant->fresh()->isAccountActive());
    }
}
