<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutDemande;
use App\Models\DemandeAdhesion;
use App\Models\Utilisateur;
use App\Notifications\AccountActivationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountActivationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function spaHeaders(): array
    {
        return [
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/activer-compte',
            'Accept' => 'application/json',
        ];
    }

    private function createPresident(): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'Martin',
            'prenom' => 'Emma',
            'email' => 'emma.president@univ-lyon2.fr',
            'mot_de_passe' => 'AgoraLyon2026',
            'role' => Role::PRESIDENT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
        ]);
    }

    private function extractTokenFromNotification(Utilisateur $utilisateur): string
    {
        $capturedToken = '';

        Notification::assertSentTo(
            $utilisateur,
            AccountActivationNotification::class,
            function (AccountActivationNotification $notification) use ($utilisateur, &$capturedToken): bool {
                $mail = $notification->toMail($utilisateur);
                $queryString = (string) parse_url($mail->actionUrl, PHP_URL_QUERY);
                parse_str($queryString, $params);
                $capturedToken = (string) ($params['token'] ?? '');

                return str_contains($mail->actionUrl, '/activer-compte?')
                    && $capturedToken !== ''
                    && ($params['email'] ?? '') === $utilisateur->email;
            }
        );

        $this->assertNotSame('', $capturedToken);

        return $capturedToken;
    }

    public function test_accepting_request_generates_hashed_token_sends_notification_and_completes_activation_and_login(): void
    {
        Notification::fake();

        $president = $this->createPresident();
        $demande = DemandeAdhesion::create([
            'nom' => 'Morel',
            'prenom' => 'Camille',
            'email' => 'camille.morel@univ-lyon2.fr',
            'numero_etudiant' => '22610901',
            'date_demande' => now(),
            'statut' => StatutDemande::EN_ATTENTE,
        ]);

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => $president->email,
                'password' => 'AgoraLyon2026',
            ])
            ->assertOk();

        $acceptResponse = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/demandes-adhesion/{$demande->id}/accepter");

        // Jamais de token ni de mot de passe exposé dans la réponse API
        $acceptResponse->assertOk()
            ->assertJsonMissingPath('token')
            ->assertJsonMissingPath('activation_token')
            ->assertJsonMissingPath('utilisateur.mot_de_passe');

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/logout')
            ->assertOk();

        $etudiant = Utilisateur::where('email', 'camille.morel@univ-lyon2.fr')->firstOrFail();
        $rawToken = $this->extractTokenFromNotification($etudiant);

        // Le token en base (password_reset_tokens) doit être haché, jamais stocké en clair
        $tokenRow = DB::table('password_reset_tokens')
            ->where('email', $etudiant->email)
            ->first();

        $this->assertNotNull($tokenRow);
        $this->assertNotSame($rawToken, $tokenRow->token);
        $this->assertTrue(Hash::check($rawToken, $tokenRow->token));

        // Activation avec token valide et mot de passe conforme (12+ chars, 1 majuscule, 1 chiffre)
        $newPassword = 'CamilleAgora2026';

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/activation-mot-de-passe', [
                'email' => $etudiant->email,
                'token' => $rawToken,
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])
            ->assertOk();

        // Le token est supprimé après utilisation
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $etudiant->email,
        ]);

        // Impossible de réutiliser le même token une seconde fois
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/activation-mot-de-passe', [
                'email' => $etudiant->email,
                'token' => $rawToken,
                'password' => 'AutreMotDePasse2026',
                'password_confirmation' => 'AutreMotDePasse2026',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_OR_EXPIRED_TOKEN');

        // Connexion réussie avec le nouveau mot de passe défini par l'étudiant
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => $etudiant->email,
                'password' => $newPassword,
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $etudiant->id)
            ->assertJsonPath('user.role', 'ETUDIANT');

        $this->withHeaders($this->spaHeaders())
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.email', $etudiant->email);
    }

    public function test_activation_rejects_invalid_token_expired_token_and_weak_passwords(): void
    {
        Notification::fake();

        $president = $this->createPresident();
        $demande = DemandeAdhesion::create([
            'nom' => 'Dupuis',
            'prenom' => 'Léo',
            'email' => 'leo.dupuis@univ-lyon2.fr',
            'numero_etudiant' => '22610902',
            'date_demande' => now(),
            'statut' => StatutDemande::EN_ATTENTE,
        ]);

        Sanctum::actingAs($president);
        $this->postJson("/api/demandes-adhesion/{$demande->id}/accepter")->assertOk();

        $etudiant = Utilisateur::where('email', 'leo.dupuis@univ-lyon2.fr')->firstOrFail();
        $rawToken = $this->extractTokenFromNotification($etudiant);

        // Mot de passe trop court / sans majuscule / sans chiffre / non confirmé -> 422
        $this->postJson('/api/activation-mot-de-passe', [
            'email' => $etudiant->email,
            'token' => $rawToken,
            'password' => 'court1A',
            'password_confirmation' => 'court1A',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        $this->postJson('/api/activation-mot-de-passe', [
            'email' => $etudiant->email,
            'token' => $rawToken,
            'password' => 'sansmajuscule2026',
            'password_confirmation' => 'sansmajuscule2026',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        $this->postJson('/api/activation-mot-de-passe', [
            'email' => $etudiant->email,
            'token' => $rawToken,
            'password' => 'SansChiffreValide',
            'password_confirmation' => 'SansChiffreValide',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        // Token invalide -> 422
        $this->postJson('/api/activation-mot-de-passe', [
            'email' => $etudiant->email,
            'token' => 'token-totalement-invalide',
            'password' => 'ValidePassword2026',
            'password_confirmation' => 'ValidePassword2026',
        ])->assertStatus(422)->assertJsonPath('code', 'INVALID_OR_EXPIRED_TOKEN');

        // Expiration du token (> expire minutes configurées dans auth.passwords.users.expire)
        $expireMinutes = (int) config('auth.passwords.users.expire', 60);
        DB::table('password_reset_tokens')
            ->where('email', $etudiant->email)
            ->update(['created_at' => now()->subMinutes($expireMinutes + 5)]);

        $this->postJson('/api/activation-mot-de-passe', [
            'email' => $etudiant->email,
            'token' => $rawToken,
            'password' => 'ValidePassword2026',
            'password_confirmation' => 'ValidePassword2026',
        ])->assertStatus(422)->assertJsonPath('code', 'INVALID_OR_EXPIRED_TOKEN');
    }

    public function test_revoked_student_cannot_activate_account(): void
    {
        Notification::fake();

        $president = $this->createPresident();
        $demande = DemandeAdhesion::create([
            'nom' => 'Fabre',
            'prenom' => 'Nina',
            'email' => 'nina.fabre@univ-lyon2.fr',
            'numero_etudiant' => '22610903',
            'date_demande' => now(),
            'statut' => StatutDemande::EN_ATTENTE,
        ]);

        Sanctum::actingAs($president);
        $this->postJson("/api/demandes-adhesion/{$demande->id}/accepter")->assertOk();

        $etudiant = Utilisateur::where('email', 'nina.fabre@univ-lyon2.fr')->firstOrFail();
        $rawToken = $this->extractTokenFromNotification($etudiant);

        $etudiant->update([
            'statut_adhesion' => StatutAdhesion::REVOQUEE,
            'motif_revocation' => 'Révocation avant activation.',
            'date_revocation' => now(),
        ]);

        $this->postJson('/api/activation-mot-de-passe', [
            'email' => $etudiant->email,
            'token' => $rawToken,
            'password' => 'NinaPassword2026',
            'password_confirmation' => 'NinaPassword2026',
        ])->assertStatus(403)->assertJsonPath('code', 'MEMBERSHIP_REVOKED');
    }
}
