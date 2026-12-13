<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\TypePublication;
use App\Models\Annonce;
use App\Models\AnnonceImage;
use App\Models\Utilisateur;
use App\Services\HtmlContentSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnnonceEditorialPublicationsTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private const VALID_JPEG_BASE64 = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==';

    private const VALID_WEBP_BASE64 = 'UklGRh4AAABXRUJQVlA4TBEAAAAvAAAAAAfQ//73v/+BiOh/AAA=';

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
            'mot_de_passe' => 'EliteAgadir2026',
            'numero_etudiant' => $numero,
            'role' => $role,
            'statut_adhesion' => $role === Role::ADMINISTRATEUR ? null : $statut,
            'compte_actif' => true,
        ]);
    }

    private function makeValidPng(string $name = 'photo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::VALID_PNG_BASE64));
    }

    private function makeValidJpeg(string $name = 'photo.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::VALID_JPEG_BASE64));
    }

    private function makeValidWebp(string $name = 'photo.webp'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::VALID_WEBP_BASE64));
    }

    public function test_short_announcement_supports_brief_content_with_and_without_cover_and_rejects_gallery(): void
    {
        Storage::fake('public');

        $president = $this->createUser(Role::PRESIDENT, 'president@uiz.ma', '22520001');
        Sanctum::actingAs($president);

        // Contenu très court accepté (aucune longueur minimale artificielle)
        $shortResp = $this->postJson('/api/annonces', [
            'type_publication' => 'ANNONCE_COURTE',
            'titre' => 'Changement de salle',
            'resume' => 'La réunion passe en salle B12.',
            'categorie' => 'Campus',
            'contenu' => 'Salle B12.',
        ]);

        $shortResp->assertCreated()
            ->assertJsonPath('annonce.type_publication', 'ANNONCE_COURTE')
            ->assertJsonPath('annonce.type_label', 'Annonce courte')
            ->assertJsonPath('annonce.resume', 'La réunion passe en salle B12.')
            ->assertJsonPath('annonce.contenu', 'Salle B12.')
            ->assertJsonPath('annonce.image_path', null)
            ->assertJsonCount(0, 'annonce.images_supplementaires');

        // Création avec image de couverture
        $withCover = $this->post('/api/annonces', [
            'type_publication' => 'ANNONCE_COURTE',
            'titre' => 'Rappel réunion hebdomadaire',
            'resume' => 'Rendez-vous jeudi à 17h au Centre d’Excellence IT.',
            'categorie' => 'Vie associative',
            'contenu' => 'OK',
            'image' => $this->makeValidPng('couverture.png'),
        ], ['Accept' => 'application/json']);

        $withCover->assertCreated()
            ->assertJsonPath('annonce.type_publication', 'ANNONCE_COURTE')
            ->assertJsonPath('annonce.contenu', 'OK');
        Storage::disk('public')->assertExists((string) $withCover->json('annonce.image_path'));

        // Rejet si des images supplémentaires sont attachées à une annonce courte
        $this->post('/api/annonces', [
            'type_publication' => 'ANNONCE_COURTE',
            'titre' => 'Annonce avec galerie interdite',
            'resume' => 'Ne doit pas accepter une galerie.',
            'categorie' => 'Campus',
            'contenu' => 'Texte court.',
            'images_supplementaires' => [$this->makeValidJpeg('extra.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['images_supplementaires']);
    }

    public function test_detailed_article_creation_preserves_safe_html_and_stores_gallery_images(): void
    {
        Storage::fake('public');

        $secretaire = $this->createUser(Role::SECRETAIRE, 'secretaire@uiz.ma', '22520002');
        Sanctum::actingAs($secretaire);

        $html = '<h2>Bilan du Hackathon ELITE</h2>'
            .'<p>Plus de <strong>80 étudiants</strong> ont participé avec <em>enthousiasme</em>.</p>'
            .'<h3>Temps forts</h3>'
            .'<ul><li>Atelier architecture cloud</li><li>Pitch final devant le jury</li></ul>'
            .'<ol><li>Phase d’idéation</li><li>Prototypage</li></ol>'
            .'<p>Voir le programme sur <a href="https://uiz.ac.ma/elite">le portail UIZ</a>.</p>';

        $response = $this->post('/api/annonces', [
            'type_publication' => 'ARTICLE_DETAILLE',
            'titre' => 'Retour complet sur le Hackathon ELITE 2026',
            'resume' => 'Retour détaillé sur les projets récompensés et les ateliers menés à Agadir.',
            'categorie' => 'Événements',
            'contenu' => $html,
            'image' => $this->makeValidJpeg('cover.jpg'),
            'images_supplementaires' => [
                $this->makeValidPng('galerie-1.png'),
                $this->makeValidWebp('galerie-2.webp'),
            ],
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('annonce.type_publication', 'ARTICLE_DETAILLE')
            ->assertJsonPath('annonce.type_label', 'Article détaillé')
            ->assertJsonPath('annonce.resume', 'Retour détaillé sur les projets récompensés et les ateliers menés à Agadir.')
            ->assertJsonCount(2, 'annonce.images_supplementaires');

        $articleId = $response->json('annonce.id');
        $savedHtml = (string) $response->json('annonce.contenu');

        $this->assertStringContainsString('<h2>Bilan du Hackathon ELITE</h2>', $savedHtml);
        $this->assertStringContainsString('<h3>Temps forts</h3>', $savedHtml);
        $this->assertStringContainsString('<strong>80 étudiants</strong>', $savedHtml);
        $this->assertStringContainsString('<em>enthousiasme</em>', $savedHtml);
        $this->assertStringContainsString('<ul><li>Atelier architecture cloud</li><li>Pitch final devant le jury</li></ul>', $savedHtml);
        $this->assertStringContainsString('<ol><li>Phase d’idéation</li><li>Prototypage</li></ol>', $savedHtml);
        $this->assertStringContainsString('href="https://uiz.ac.ma/elite"', $savedHtml);
        $this->assertStringContainsString('rel="noopener noreferrer"', $savedHtml);

        $coverPath = (string) $response->json('annonce.image_path');
        $galleryId0 = $response->json('annonce.images_supplementaires.0.id');
        $galleryId1 = $response->json('annonce.images_supplementaires.1.id');
        $galleryUrl0 = (string) $response->json('annonce.images_supplementaires.0.image_url');
        $galleryUrl1 = (string) $response->json('annonce.images_supplementaires.1.image_url');

        $galleryPath0 = (string) AnnonceImage::findOrFail($galleryId0)->image_path;
        $galleryPath1 = (string) AnnonceImage::findOrFail($galleryId1)->image_path;

        Storage::disk('public')->assertExists($coverPath);
        Storage::disk('public')->assertExists($galleryPath0);
        Storage::disk('public')->assertExists($galleryPath1);

        $this->assertStringStartsWith('annonces/', $galleryPath0);
        $this->assertStringStartsWith('annonces/', $galleryPath1);
        $this->assertStringContainsString('/storage/'.$galleryPath0, $galleryUrl0);
        $this->assertStringContainsString('/storage/'.$galleryPath1, $galleryUrl1);
        $this->assertDatabaseCount('annonce_images', 2);

        // Vérifier consultation publique sur /api/annonces et /api/annonces/{id}
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/annonces?type_publication=ARTICLE_DETAILLE')
            ->assertOk()
            ->assertJsonCount(1, 'annonces')
            ->assertJsonPath('annonces.0.id', $articleId)
            ->assertJsonCount(2, 'annonces.0.images_supplementaires');

        $this->getJson("/api/annonces/{$articleId}")
            ->assertOk()
            ->assertJsonPath('annonce.id', $articleId)
            ->assertJsonPath('annonce.type_publication', 'ARTICLE_DETAILLE')
            ->assertJsonCount(2, 'annonce.images_supplementaires');

        $this->getJson('/api/annonces/999999')->assertNotFound();
    }

    public function test_article_update_gallery_management_type_conversion_and_delete_cleanup(): void
    {
        Storage::fake('public');

        $president = $this->createUser(Role::PRESIDENT, 'president-upd@uiz.ma', '22520003');
        Sanctum::actingAs($president);

        // 1. Créer un article avec couverture + 2 images supplémentaires
        $created = $this->post('/api/annonces', [
            'type_publication' => 'ARTICLE_DETAILLE',
            'titre' => 'Programme de formation IA',
            'resume' => 'Découvrez les modules de la formation IA pour étudiants.',
            'categorie' => 'Campus',
            'contenu' => '<h2>Objectifs</h2><p>Former les étudiants aux bases du machine learning.</p>',
            'image' => $this->makeValidPng('cover.png'),
            'images_supplementaires' => [
                $this->makeValidPng('img-1.png'),
                $this->makeValidJpeg('img-2.jpg'),
            ],
        ], ['Accept' => 'application/json'])->assertCreated();

        $id = $created->json('annonce.id');
        $coverPath = (string) $created->json('annonce.image_path');
        $img1Id = $created->json('annonce.images_supplementaires.0.id');
        $img2Id = $created->json('annonce.images_supplementaires.1.id');
        $img1Path = (string) AnnonceImage::findOrFail($img1Id)->image_path;
        $img2Path = (string) AnnonceImage::findOrFail($img2Id)->image_path;

        // 2. Modifier : supprimer img-1 et ajouter img-3
        $updated = $this->post("/api/annonces/{$id}", [
            '_method' => 'PUT',
            'type_publication' => 'ARTICLE_DETAILLE',
            'titre' => 'Programme de formation IA — Mise à jour',
            'resume' => 'Nouvelles dates et supports ajoutés pour la formation IA.',
            'categorie' => 'Campus',
            'contenu' => '<h2>Objectifs mis à jour</h2><p>Nouveau planning disponible.</p>',
            'supprimer_images_ids' => [$img1Id],
            'images_supplementaires' => [$this->makeValidWebp('img-3.webp')],
        ], ['Accept' => 'application/json'])->assertOk();

        $updated->assertJsonCount(2, 'annonce.images_supplementaires');
        $img3Id = $updated->json('annonce.images_supplementaires.1.id');
        $img3Path = (string) AnnonceImage::findOrFail($img3Id)->image_path;

        Storage::disk('public')->assertExists($coverPath);
        Storage::disk('public')->assertMissing($img1Path);
        Storage::disk('public')->assertExists($img2Path);
        Storage::disk('public')->assertExists($img3Path);

        // 3. Passer l'article en ANNONCE_COURTE : doit nettoyer toute la galerie en base et sur disque
        $converted = $this->post("/api/annonces/{$id}", [
            '_method' => 'PUT',
            'type_publication' => 'ANNONCE_COURTE',
            'titre' => 'Formation IA — Rappel rapide',
            'resume' => 'Rappel des horaires de la session d’ouverture.',
            'categorie' => 'Campus',
            'contenu' => 'Rendez-vous demain à 14h en salle A1.',
        ], ['Accept' => 'application/json'])->assertOk();

        $converted->assertJsonPath('annonce.type_publication', 'ANNONCE_COURTE')
            ->assertJsonCount(0, 'annonce.images_supplementaires');

        Storage::disk('public')->assertExists($coverPath);
        Storage::disk('public')->assertMissing($img2Path);
        Storage::disk('public')->assertMissing($img3Path);
        $this->assertDatabaseCount('annonce_images', 0);

        // 4. Créer un second article avec couverture + galerie, puis le supprimer -> tout doit être nettoyé
        $toDelete = $this->post('/api/annonces', [
            'type_publication' => 'ARTICLE_DETAILLE',
            'titre' => 'Article temporaire à supprimer',
            'resume' => 'Cet article sera supprimé pour vérifier le nettoyage complet.',
            'categorie' => 'Vie associative',
            'contenu' => '<p>Contenu de test pour suppression complète.</p>',
            'image' => $this->makeValidJpeg('del-cover.jpg'),
            'images_supplementaires' => [$this->makeValidPng('del-extra.png')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $delId = $toDelete->json('annonce.id');
        $delCover = (string) $toDelete->json('annonce.image_path');
        $delExtraId = $toDelete->json('annonce.images_supplementaires.0.id');
        $delExtra = (string) AnnonceImage::findOrFail($delExtraId)->image_path;

        $this->deleteJson("/api/annonces/{$delId}")->assertOk();
        Storage::disk('public')->assertMissing($delCover);
        Storage::disk('public')->assertMissing($delExtra);
        $this->assertDatabaseMissing('annonces', ['id' => $delId]);
        $this->assertDatabaseMissing('annonce_images', ['annonce_id' => $delId]);
    }

    public function test_dangerous_html_is_rejected_and_sanitizer_strips_xss_vectors(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'president-xss@uiz.ma', '22520004');
        Sanctum::actingAs($president);

        $dangerousPayloads = [
            '<p>Bonjour</p><script>alert(1)</script>',
            '<p onclick="alert(1)">Texte cliquable</p>',
            '<p><a href="javascript:alert(1)">Lien malveillant</a></p>',
            '<p><img src="x" onerror="alert(1)" /></p>',
            '<iframe src="https://evil.example"></iframe><p>Texte</p>',
            '<p><a href="data:text/html;base64,PHNjcmlwdD4=">Payload</a></p>',
        ];

        foreach ($dangerousPayloads as $badHtml) {
            $this->postJson('/api/annonces', [
                'type_publication' => 'ARTICLE_DETAILLE',
                'titre' => 'Tentative XSS',
                'resume' => 'Résumé de test de sécurité.',
                'categorie' => 'Vie associative',
                'contenu' => $badHtml,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['contenu']);
        }

        // Contenu HTML vide (uniquement des balises vides) rejeté
        $this->postJson('/api/annonces', [
            'type_publication' => 'ARTICLE_DETAILLE',
            'titre' => 'Article vide',
            'resume' => 'Résumé présent mais contenu vide.',
            'categorie' => 'Vie associative',
            'contenu' => '<p><br></p>   ',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['contenu']);

        // Vérification directe en défense en profondeur du sanitizer
        $sanitizer = app(HtmlContentSanitizer::class);
        $cleaned = $sanitizer->sanitize(
            '<h2>Titre sûr</h2><script>steal()</script><p onclick="bad()">Texte <strong>gras</strong></p>'
            .'<p><a href="javascript:alert(1)">Danger</a> <a href="https://uiz.ac.ma">Sûr</a></p>'
        );

        $this->assertStringNotContainsString('<script', $cleaned);
        $this->assertStringNotContainsString('steal()', $cleaned);
        $this->assertStringNotContainsString('onclick', $cleaned);
        $this->assertStringNotContainsString('javascript:', $cleaned);
        $this->assertStringContainsString('<h2>Titre sûr</h2>', $cleaned);
        $this->assertStringContainsString('<strong>gras</strong>', $cleaned);
        $this->assertStringContainsString('href="https://uiz.ac.ma"', $cleaned);
    }

    public function test_gallery_limit_and_invalid_gallery_file_are_rejected(): void
    {
        Storage::fake('public');

        $president = $this->createUser(Role::PRESIDENT, 'president-lim@uiz.ma', '22520005');
        Sanctum::actingAs($president);

        // Plus de 8 images supplémentaires rejetées
        $tooMany = [];
        for ($i = 0; $i < Annonce::MAX_ADDITIONAL_IMAGES + 1; $i++) {
            $tooMany[] = $this->makeValidPng("img-{$i}.png");
        }

        $this->post('/api/annonces', [
            'type_publication' => 'ARTICLE_DETAILLE',
            'titre' => 'Trop d’images',
            'resume' => 'Test de limite de galerie.',
            'categorie' => 'Campus',
            'contenu' => '<p>Contenu valide.</p>',
            'images_supplementaires' => $tooMany,
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['images_supplementaires']);

        // Fichier falsifié (MIME spoofing) dans la galerie rejeté
        $spoofed = UploadedFile::fake()->createWithContent('fake.png', '<?php echo 1; ?>');
        $this->post('/api/annonces', [
            'type_publication' => 'ARTICLE_DETAILLE',
            'titre' => 'Image galerie invalide',
            'resume' => 'Test de validation MIME galerie.',
            'categorie' => 'Campus',
            'contenu' => '<p>Contenu valide.</p>',
            'images_supplementaires' => [$spoofed],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['images_supplementaires.0']);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_legacy_announcements_without_resume_remain_compatible_and_accessible(): void
    {
        $president = $this->createUser(Role::PRESIDENT, 'president-leg@uiz.ma', '22520006');

        $legacy = Annonce::create([
            'titre' => 'Ancienne annonce migrée',
            'categorie' => 'Vie associative',
            'contenu' => 'Contenu historique conservé intégralement après migration.',
            'date_publication' => now()->subDays(3),
            'utilisateur_id' => $president->id,
        ]);

        $this->assertSame(TypePublication::ANNONCE_COURTE, $legacy->fresh()->resolvedType());

        $this->getJson("/api/annonces/{$legacy->id}")
            ->assertOk()
            ->assertJsonPath('annonce.id', $legacy->id)
            ->assertJsonPath('annonce.type_publication', 'ANNONCE_COURTE')
            ->assertJsonPath('annonce.type_label', 'Annonce courte')
            ->assertJsonPath('annonce.resume', 'Contenu historique conservé intégralement après migration.')
            ->assertJsonPath('annonce.contenu', 'Contenu historique conservé intégralement après migration.')
            ->assertJsonCount(0, 'annonce.images_supplementaires');
    }

    public function test_permissions_block_non_authorized_roles_and_revoked_accounts_on_articles(): void
    {
        $etudiant = $this->createUser(Role::ETUDIANT, 'etu-ed@uiz.ma', '22520010');
        $tresorier = $this->createUser(Role::TRESORIER, 'tresorier-ed@uiz.ma', '22520011');
        $admin = $this->createUser(Role::ADMINISTRATEUR, 'admin-ed@uiz.ma', null);
        $revoked = $this->createUser(Role::SECRETAIRE, 'revoked-ed@uiz.ma', '22520012', StatutAdhesion::REVOQUEE);

        $articlePayload = [
            'type_publication' => 'ARTICLE_DETAILLE',
            'titre' => 'Article non autorisé',
            'resume' => 'Résumé non autorisé.',
            'categorie' => 'Vie associative',
            'contenu' => '<p>Contenu d’article.</p>',
        ];

        $this->postJson('/api/annonces', $articlePayload)->assertUnauthorized();

        foreach ([$etudiant, $tresorier, $admin] as $user) {
            Sanctum::actingAs($user);
            $this->postJson('/api/annonces', $articlePayload)
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN_ROLE');
        }

        Sanctum::actingAs($revoked);
        $this->postJson('/api/annonces', $articlePayload)
            ->assertForbidden()
            ->assertJsonPath('code', 'MEMBERSHIP_REVOKED');
    }
}
