<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Models\Utilisateur;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SanctumAuthenticationTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_unauthenticated_request_to_me_returns_401_json(): void
    {
        $response = $this->withHeaders($this->spaHeaders())
            ->getJson('/api/me');

        $response->assertStatus(401);
    }

    public function test_login_succeeds_for_administrateur_without_statut_adhesion_and_me_works(): void
    {
        $admin = Utilisateur::create([
            'nom' => 'Admin',
            'prenom' => 'Système',
            'email' => 'admin@clubmanager.test',
            'mot_de_passe' => 'AgoraLyon2026',
            'role' => Role::ADMINISTRATEUR,
            'statut_adhesion' => null,
            'demande_adhesion_id' => null,
        ]);

        $loginResponse = $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'ADMIN@clubmanager.test',
                'password' => 'AgoraLyon2026',
                'remember' => true,
            ]);

        $loginResponse->assertOk()
            ->assertJsonPath('user.id', $admin->id)
            ->assertJsonPath('user.role', 'ADMINISTRATEUR')
            ->assertJsonPath('user.role_label', 'Administrateur')
            ->assertJsonPath('user.statut_adhesion', null)
            ->assertJsonMissingPath('user.mot_de_passe')
            ->assertJsonMissingPath('user.remember_token');

        $this->assertNotNull($admin->fresh()->remember_token);

        $meResponse = $this->withHeaders($this->spaHeaders())
            ->getJson('/api/me');

        $meResponse->assertOk()
            ->assertJsonPath('user.id', $admin->id)
            ->assertJsonPath('user.role', 'ADMINISTRATEUR');
    }

    public function test_login_fails_with_invalid_credentials_and_validation_errors(): void
    {
        Utilisateur::create([
            'nom' => 'Laurent',
            'prenom' => 'Manon',
            'email' => 'manon@univ.test',
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => '22610482',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);

        // Validation 422
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', ['email' => 'not-an-email', 'password' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);

        // Mauvais mot de passe -> 401
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'manon@univ.test',
                'password' => 'MauvaisMotDePasse',
            ])
            ->assertStatus(401)
            ->assertJsonPath('code', 'INVALID_CREDENTIALS');

        // E-mail inexistant -> 401
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'inconnu@univ.test',
                'password' => 'AgoraLyon2026',
            ])
            ->assertStatus(401)
            ->assertJsonPath('code', 'INVALID_CREDENTIALS');

        $this->assertGuest('web');
    }

    public function test_logout_invalidates_session_and_blocks_subsequent_me(): void
    {
        $etudiant = Utilisateur::create([
            'nom' => 'Laurent',
            'prenom' => 'Manon',
            'email' => 'manon.logout@univ.test',
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => '22610483',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => $etudiant->email,
                'password' => 'AgoraLyon2026',
            ])
            ->assertOk();

        $this->withHeaders($this->spaHeaders())
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.id', $etudiant->id);

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertGuest('web');

        $this->withHeaders($this->spaHeaders())
            ->getJson('/api/me')
            ->assertStatus(401);
    }

    public function test_revoked_member_cannot_login_and_active_session_is_blocked_after_revocation(): void
    {
        $revoked = Utilisateur::create([
            'nom' => 'Lefèvre',
            'prenom' => 'Sarah',
            'email' => 'sarah.revoked@univ.test',
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => '22410127',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::REVOQUEE,
            'motif_revocation' => 'Non-respect de la charte associative.',
            'date_revocation' => Carbon::parse('2026-11-02 15:00:00'),
        ]);

        // Mauvais mot de passe sur un compte révoqué -> 401 (pas de fuite de statut)
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => $revoked->email,
                'password' => 'WrongPassword123',
            ])
            ->assertStatus(401);

        // Bon mot de passe sur un compte révoqué -> 403 MEMBERSHIP_REVOKED sans session
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => $revoked->email,
                'password' => 'AgoraLyon2026',
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'MEMBERSHIP_REVOKED')
            ->assertJsonPath('motif_revocation', 'Non-respect de la charte associative.');

        $this->assertGuest('web');

        // Révocation en cours de session active -> accès bloqué immédiatement sur /api/me
        $activeMember = Utilisateur::create([
            'nom' => 'Morel',
            'prenom' => 'Tom',
            'email' => 'tom.morel@univ.test',
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => '22610999',
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => $activeMember->email,
                'password' => 'AgoraLyon2026',
            ])
            ->assertOk();

        $activeMember->update([
            'statut_adhesion' => StatutAdhesion::REVOQUEE,
            'motif_revocation' => 'Révocation en cours de session.',
            'date_revocation' => now(),
        ]);

        $this->withHeaders($this->spaHeaders())
            ->getJson('/api/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 'MEMBERSHIP_REVOKED');

        $this->assertGuest('web');
    }

    public function test_sanctum_csrf_cookie_endpoint_sets_xsrf_cookie(): void
    {
        $response = $this->withHeaders($this->spaHeaders())
            ->get('/sanctum/csrf-cookie');

        $response->assertNoContent();
        $response->assertCookie('XSRF-TOKEN');
    }
}
