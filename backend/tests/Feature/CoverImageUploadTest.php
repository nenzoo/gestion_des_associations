<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutInscription;
use App\Models\Annonce;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CoverImageUploadTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private const VALID_JPEG_BASE64 = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==';

    private const VALID_WEBP_BASE64 = 'UklGRh4AAABXRUJQVlA4TBEAAAAvAAAAAAfQ//73v/+BiOh/AAA=';

    private function createUser(
        Role $role,
        string $email,
        ?string $numero = null,
    ): Utilisateur {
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

    private function makeValidPng(string $name = 'cover.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::VALID_PNG_BASE64));
    }

    private function makeValidJpeg(string $name = 'cover.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::VALID_JPEG_BASE64));
    }

    private function makeValidWebp(string $name = 'cover.webp'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::VALID_WEBP_BASE64));
    }

    private function validEventPayload(array $overrides = []): array
    {
        return array_merge([
            'titre' => 'Gala annuel de printemps',
            'description' => 'Soirée festive annuelle de toute l’association sur le campus.',
            'date_evenement' => now()->addDays(10)->toIso8601String(),
            'lieu' => 'Grand Amphithéâtre',
            'categorie' => 'Soirée',
            'capacite_max' => 120,
            'tarif' => '15.00',
        ], $overrides);
    }

    private function validAnnoncePayload(array $overrides = []): array
    {
        return array_merge([
            'type_publication' => 'ANNONCE_COURTE',
            'titre' => 'Ouverture des inscriptions au gala',
            'resume' => 'Inscriptions ouvertes dès aujourd’hui pour le gala annuel.',
            'categorie' => 'Vie associative',
            'contenu' => 'Les inscriptions au gala annuel sont désormais ouvertes à tous les membres.',
        ], $overrides);
    }

    public function test_event_creation_with_jpeg_png_and_webp_and_without_image(): void
    {
        Storage::fake('public');

        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        Sanctum::actingAs($president);

        // 1. Création avec PNG
        $pngResp = $this->post('/api/evenements', $this->validEventPayload([
            'titre' => 'Événement PNG',
            'image' => $this->makeValidPng('affiche.png'),
        ]), ['Accept' => 'application/json']);

        $pngResp->assertCreated();
        $pngPath = $pngResp->json('evenement.image_path');
        $pngUrl = $pngResp->json('evenement.image_url');

        $this->assertIsString($pngPath);
        $this->assertStringStartsWith('evenements/', $pngPath);
        $this->assertStringEndsWith('.png', $pngPath);
        $this->assertStringContainsString('/storage/'.$pngPath, (string) $pngUrl);
        Storage::disk('public')->assertExists($pngPath);

        // Vérifier que la route publique /storage/evenements/... sert réellement le fichier
        $this->get('/storage/'.$pngPath)->assertOk();

        // 2. Création avec JPEG
        $jpegResp = $this->post('/api/evenements', $this->validEventPayload([
            'titre' => 'Événement JPEG',
            'image' => $this->makeValidJpeg('affiche.jpeg'),
        ]), ['Accept' => 'application/json']);

        $jpegResp->assertCreated();
        $jpegPath = $jpegResp->json('evenement.image_path');
        $this->assertStringStartsWith('evenements/', (string) $jpegPath);
        $this->assertStringEndsWith('.jpg', (string) $jpegPath);
        Storage::disk('public')->assertExists((string) $jpegPath);

        // 3. Création avec WebP
        $webpResp = $this->post('/api/evenements', $this->validEventPayload([
            'titre' => 'Événement WebP',
            'image' => $this->makeValidWebp('affiche.webp'),
        ]), ['Accept' => 'application/json']);

        $webpResp->assertCreated();
        $webpPath = $webpResp->json('evenement.image_path');
        $this->assertStringStartsWith('evenements/', (string) $webpPath);
        $this->assertStringEndsWith('.webp', (string) $webpPath);
        Storage::disk('public')->assertExists((string) $webpPath);

        // 4. Création sans image
        $noImgResp = $this->postJson('/api/evenements', $this->validEventPayload([
            'titre' => 'Événement sans image',
        ]));

        $noImgResp->assertCreated()
            ->assertJsonPath('evenement.image_path', null)
            ->assertJsonPath('evenement.image_url', null);

        // Vérifier exposition dans le catalogue public
        $publicResp = $this->getJson('/api/evenements');
        $publicResp->assertOk();
        $publicEvents = collect($publicResp->json('evenements'));
        $pngItem = $publicEvents->firstWhere('titre', 'Événement PNG');
        $this->assertNotNull($pngItem);
        $this->assertSame($pngPath, $pngItem['image_path']);
        $this->assertSame($pngUrl, $pngItem['image_url']);
    }

    public function test_event_update_replace_remove_and_delete_cleanup(): void
    {
        Storage::fake('public');

        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        Sanctum::actingAs($president);

        // Création avec image initiale PNG
        $created = $this->post('/api/evenements', $this->validEventPayload([
            'image' => $this->makeValidPng('initial.png'),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $eventId = $created->json('evenement.id');
        $initialPath = $created->json('evenement.image_path');
        Storage::disk('public')->assertExists($initialPath);

        // Mise à jour texte seul : l'image existante est conservée
        $keepResp = $this->post("/api/evenements/{$eventId}", array_merge($this->validEventPayload([
            'titre' => 'Gala annuel modifié',
        ]), ['_method' => 'PUT']), ['Accept' => 'application/json']);

        $keepResp->assertOk()
            ->assertJsonPath('evenement.titre', 'Gala annuel modifié')
            ->assertJsonPath('evenement.image_path', $initialPath);
        Storage::disk('public')->assertExists($initialPath);

        // Remplacement de l'image par un JPEG via POST + _method=PUT
        $replaceResp = $this->post("/api/evenements/{$eventId}", array_merge($this->validEventPayload([
            'titre' => 'Gala annuel remplacé',
            'image' => $this->makeValidJpeg('new.jpg'),
        ]), ['_method' => 'PUT']), ['Accept' => 'application/json']);

        $replaceResp->assertOk();
        $replacedPath = $replaceResp->json('evenement.image_path');
        $this->assertNotSame($initialPath, $replacedPath);
        $this->assertStringEndsWith('.jpg', (string) $replacedPath);
        Storage::disk('public')->assertMissing($initialPath);
        Storage::disk('public')->assertExists($replacedPath);

        // Suppression de l'image uniquement (l'événement reste intact)
        $removeResp = $this->post("/api/evenements/{$eventId}", array_merge($this->validEventPayload([
            'titre' => 'Gala annuel sans image',
            'supprimer_image' => '1',
        ]), ['_method' => 'PUT']), ['Accept' => 'application/json']);

        $removeResp->assertOk()
            ->assertJsonPath('evenement.titre', 'Gala annuel sans image')
            ->assertJsonPath('evenement.image_path', null)
            ->assertJsonPath('evenement.image_url', null);
        Storage::disk('public')->assertMissing($replacedPath);

        // Remettre une image puis supprimer physiquement l'événement -> nettoie aussi l'image
        $reAddResp = $this->post("/api/evenements/{$eventId}", array_merge($this->validEventPayload([
            'image' => $this->makeValidWebp('final.webp'),
        ]), ['_method' => 'PUT']), ['Accept' => 'application/json'])->assertOk();

        $finalPath = $reAddResp->json('evenement.image_path');
        Storage::disk('public')->assertExists($finalPath);

        $this->deleteJson("/api/evenements/{$eventId}")->assertOk();
        Storage::disk('public')->assertMissing($finalPath);
    }

    public function test_event_update_failure_preserves_old_image_and_cleans_orphan_upload(): void
    {
        Storage::fake('public');

        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $studentA = $this->createUser(Role::ETUDIANT, 'adam@univ-lyon2.fr', '22510201');
        $studentB = $this->createUser(Role::ETUDIANT, 'chloe@univ-lyon2.fr', '22510202');

        Sanctum::actingAs($president);

        $created = $this->post('/api/evenements', $this->validEventPayload([
            'capacite_max' => 5,
            'image' => $this->makeValidPng('original.png'),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $eventId = $created->json('evenement.id');
        $originalPath = $created->json('evenement.image_path');

        // 2 inscriptions actives
        Inscription::create([
            'utilisateur_id' => $studentA->id,
            'evenement_id' => $eventId,
            'date_inscription' => now(),
            'statut' => StatutInscription::ACTIVE,
        ]);
        Inscription::create([
            'utilisateur_id' => $studentB->id,
            'evenement_id' => $eventId,
            'date_inscription' => now(),
            'statut' => StatutInscription::ACTIVE,
        ]);

        // Tentative de mise à jour invalide (capacite_max < 2 inscrits) AVEC nouvelle image
        $failed = $this->post("/api/evenements/{$eventId}", array_merge($this->validEventPayload([
            'capacite_max' => 1,
            'image' => $this->makeValidJpeg('should-not-remain.jpg'),
        ]), ['_method' => 'PUT']), ['Accept' => 'application/json']);

        $failed->assertStatus(422)
            ->assertJsonPath('code', 'CAPACITY_BELOW_REGISTRATIONS');

        // L'ancienne image doit être intacte en base et sur le disque, et aucun fichier orphelin ne doit rester
        $event = Evenement::findOrFail($eventId);
        $this->assertSame($originalPath, $event->image_path);
        Storage::disk('public')->assertExists($originalPath);
        $this->assertCount(1, Storage::disk('public')->files('evenements'));

        // Annuler l'événement ne supprime pas l'image (conservation historique)
        $this->postJson("/api/evenements/{$eventId}/annuler")->assertOk();
        Storage::disk('public')->assertExists($originalPath);
    }

    public function test_announcement_create_replace_remove_and_delete_with_images(): void
    {
        Storage::fake('public');

        $secretaire = $this->createUser(Role::SECRETAIRE, 'lea@univ-lyon2.fr', '22510102');
        Sanctum::actingAs($secretaire);

        // 1. Création sans image
        $noImg = $this->postJson('/api/annonces', $this->validAnnoncePayload([
            'titre' => 'Annonce sans image',
        ]))->assertCreated();
        $noImg->assertJsonPath('annonce.image_path', null)
            ->assertJsonPath('annonce.image_url', null);

        // 2. Création avec image PNG
        $withImg = $this->post('/api/annonces', $this->validAnnoncePayload([
            'titre' => 'Annonce avec affiche',
            'image' => $this->makeValidPng('annonce.png'),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $annonceId = $withImg->json('annonce.id');
        $initialPath = $withImg->json('annonce.image_path');
        $initialDate = $withImg->json('annonce.date_publication');
        $this->assertStringStartsWith('annonces/', (string) $initialPath);
        $this->assertStringEndsWith('.png', (string) $initialPath);
        Storage::disk('public')->assertExists($initialPath);

        // Vérifier que la route publique /storage/annonces/... sert le fichier
        $this->get('/storage/'.$initialPath)->assertOk();

        // 3. Remplacement de l'image par WebP (date_publication et auteur restent immuables)
        $replaced = $this->post("/api/annonces/{$annonceId}", array_merge($this->validAnnoncePayload([
            'titre' => 'Annonce mise à jour',
            'image' => $this->makeValidWebp('annonce-v2.webp'),
        ]), ['_method' => 'PUT']), ['Accept' => 'application/json'])->assertOk();

        $replacedPath = $replaced->json('annonce.image_path');
        $this->assertNotSame($initialPath, $replacedPath);
        $this->assertStringEndsWith('.webp', (string) $replacedPath);
        $this->assertSame($initialDate, $replaced->json('annonce.date_publication'));
        $this->assertSame($secretaire->id, $replaced->json('annonce.utilisateur_id'));
        Storage::disk('public')->assertMissing($initialPath);
        Storage::disk('public')->assertExists($replacedPath);

        // 4. Suppression de l'image uniquement sans supprimer l'annonce
        $removed = $this->post("/api/annonces/{$annonceId}", array_merge($this->validAnnoncePayload([
            'titre' => 'Annonce sans visuel',
            'supprimer_image' => '1',
        ]), ['_method' => 'PUT']), ['Accept' => 'application/json'])->assertOk();

        $removed->assertJsonPath('annonce.titre', 'Annonce sans visuel')
            ->assertJsonPath('annonce.image_path', null)
            ->assertJsonPath('annonce.image_url', null);
        Storage::disk('public')->assertMissing($replacedPath);
        $this->assertDatabaseHas('annonces', ['id' => $annonceId, 'titre' => 'Annonce sans visuel']);

        // 5. Remettre une image JPEG puis supprimer l'annonce -> fichier supprimé
        $reAdded = $this->post("/api/annonces/{$annonceId}", array_merge($this->validAnnoncePayload([
            'image' => $this->makeValidJpeg('annonce-v3.jpg'),
        ]), ['_method' => 'PUT']), ['Accept' => 'application/json'])->assertOk();

        $finalPath = $reAdded->json('annonce.image_path');
        Storage::disk('public')->assertExists($finalPath);

        $this->deleteJson("/api/annonces/{$annonceId}")->assertOk();
        Storage::disk('public')->assertMissing($finalPath);
    }

    public function test_invalid_formats_spoofed_mime_oversized_files_and_client_image_path_are_rejected(): void
    {
        Storage::fake('public');

        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        Sanctum::actingAs($president);

        // 1. Format interdit (.txt, .svg, .pdf, .gif) sur événement et annonce
        $txtFile = UploadedFile::fake()->createWithContent('notes.txt', 'hello world');
        $svgFile = UploadedFile::fake()->createWithContent('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $gifBytes = (string) base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        $gifFile = UploadedFile::fake()->createWithContent('anim.gif', $gifBytes);

        foreach ([$txtFile, $svgFile, $gifFile] as $badFile) {
            $this->post('/api/evenements', $this->validEventPayload([
                'image' => $badFile,
            ]), ['Accept' => 'application/json'])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['image']);

            $this->post('/api/annonces', $this->validAnnoncePayload([
                'image' => $badFile,
            ]), ['Accept' => 'application/json'])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['image']);
        }

        // 2. Fichier avec fausse extension .jpg mais contenu texte/PHP (MIME spoofing)
        $spoofed = UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo "hacked"; ?>');
        $this->post('/api/evenements', $this->validEventPayload([
            'image' => $spoofed,
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        $this->post('/api/annonces', $this->validAnnoncePayload([
            'image' => $spoofed,
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        // 3. Fichier trop volumineux (> 2 Mo = 2048 Ko) avec véritable en-tête PNG
        $oversizedPngContent = (string) base64_decode(self::VALID_PNG_BASE64).str_repeat('A', 2 * 1024 * 1024 + 51200);
        $oversizedFile = UploadedFile::fake()->createWithContent('huge.png', $oversizedPngContent);

        $this->post('/api/evenements', $this->validEventPayload([
            'image' => $oversizedFile,
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        $this->post('/api/annonces', $this->validAnnoncePayload([
            'image' => $oversizedFile,
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        // 4. Rejet de image_path fourni librement par le client
        $this->postJson('/api/evenements', $this->validEventPayload([
            'image_path' => 'evenements/injected.jpg',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['image_path']);

        $this->postJson('/api/annonces', $this->validAnnoncePayload([
            'image_path' => 'annonces/injected.jpg',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['image_path']);

        // Aucun fichier ne doit avoir été écrit
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_unauthorized_roles_cannot_upload_event_or_announcement_images(): void
    {
        Storage::fake('public');

        $president = $this->createUser(Role::PRESIDENT, 'emma@univ-lyon2.fr', '22510101');
        $etudiant = $this->createUser(Role::ETUDIANT, 'adam@univ-lyon2.fr', '22510201');
        $tresorier = $this->createUser(Role::TRESORIER, 'manon@univ-lyon2.fr', '22510103');
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin@clubmanager.fr', null);

        $event = Evenement::create([
            'titre' => 'Événement existant',
            'description' => 'Description complète de l’événement.',
            'date_evenement' => now()->addDays(12),
            'lieu' => 'Campus',
            'categorie' => 'Atelier',
            'capacite_max' => 50,
            'tarif' => '0.00',
            'utilisateur_id' => $president->id,
        ]);

        $annonce = Annonce::create([
            'titre' => 'Annonce existante',
            'categorie' => 'Information',
            'contenu' => 'Contenu existant de l’annonce associative.',
            'date_publication' => now(),
            'utilisateur_id' => $president->id,
        ]);

        // Invité -> 401
        $this->post('/api/evenements', $this->validEventPayload([
            'image' => $this->makeValidPng(),
        ]), ['Accept' => 'application/json'])->assertStatus(401);

        $this->post('/api/annonces', $this->validAnnoncePayload([
            'image' => $this->makeValidPng(),
        ]), ['Accept' => 'application/json'])->assertStatus(401);

        // ETUDIANT, TRESORIER, ADMINISTRATEUR -> 403
        foreach ([$etudiant, $tresorier, $admin] as $user) {
            Sanctum::actingAs($user);

            $this->post('/api/evenements', $this->validEventPayload([
                'image' => $this->makeValidPng(),
            ]), ['Accept' => 'application/json'])->assertStatus(403);

            $this->post("/api/evenements/{$event->id}", array_merge($this->validEventPayload([
                'image' => $this->makeValidPng(),
            ]), ['_method' => 'PUT']), ['Accept' => 'application/json'])->assertStatus(403);

            $this->post('/api/annonces', $this->validAnnoncePayload([
                'image' => $this->makeValidPng(),
            ]), ['Accept' => 'application/json'])->assertStatus(403);

            $this->post("/api/annonces/{$annonce->id}", array_merge($this->validAnnoncePayload([
                'image' => $this->makeValidPng(),
            ]), ['_method' => 'PUT']), ['Accept' => 'application/json'])->assertStatus(403);
        }

        // Vérifier que les données existantes sont intactes et qu'aucun fichier n'a été stocké
        $this->assertNull($event->fresh()->image_path);
        $this->assertNull($annonce->fresh()->image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
