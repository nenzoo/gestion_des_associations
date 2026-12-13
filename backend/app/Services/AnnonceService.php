<?php

namespace App\Services;

use App\Enums\TypePublication;
use App\Exceptions\BusinessRuleException;
use App\Models\Annonce;
use App\Models\AnnonceImage;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class AnnonceService
{
    public const MAX_PUBLIC_LIMIT = 50;

    public function __construct(
        private readonly CoverImageStorageService $coverImageStorage,
    ) {}

    /**
     * @return Collection<int, Annonce>
     */
    public function listPublic(
        ?string $search = null,
        ?string $categorie = null,
        ?int $limit = null,
        ?string $typePublication = null,
    ): Collection {
        $query = Annonce::query()
            ->with(['utilisateur', 'images'])
            ->orderByDesc('date_publication')
            ->orderByDesc('id');

        $cleanCategorie = trim((string) ($categorie ?? ''));
        if ($cleanCategorie !== '' && ! in_array(mb_strtoupper($cleanCategorie), ['ALL', 'TOUTES'], true)) {
            $query->where('categorie', $cleanCategorie);
        }

        $cleanType = mb_strtoupper(trim((string) ($typePublication ?? '')));
        if (in_array($cleanType, [TypePublication::ANNONCE_COURTE->value, TypePublication::ARTICLE_DETAILLE->value], true)) {
            $query->where('type_publication', $cleanType);
        }

        $cleanSearch = trim((string) ($search ?? ''));
        if ($cleanSearch !== '') {
            $like = '%'.$cleanSearch.'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery
                    ->where('titre', 'like', $like)
                    ->orWhere('resume', 'like', $like)
                    ->orWhere('contenu', 'like', $like)
                    ->orWhere('categorie', 'like', $like);
            });
        }

        if ($limit !== null && $limit > 0) {
            $query->limit(min($limit, self::MAX_PUBLIC_LIMIT));
        }

        return $query->get();
    }

    public function countAll(): int
    {
        return Annonce::query()->count();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $additionalImages
     */
    public function create(
        Utilisateur $author,
        array $data,
        ?UploadedFile $image = null,
        array $additionalImages = [],
    ): Annonce {
        $type = TypePublication::from((string) ($data['type_publication'] ?? TypePublication::ANNONCE_COURTE->value));
        $preparedContent = $this->prepareContentForStorage($type, (string) $data['contenu']);

        $uploadedPaths = [];
        $storedCoverPath = null;
        $storedGalleryPaths = [];

        try {
            if ($image !== null) {
                $storedCoverPath = $this->coverImageStorage->store($image, CoverImageStorageService::DIRECTORY_ANNONCES);
                $uploadedPaths[] = $storedCoverPath;
            }

            if ($type === TypePublication::ARTICLE_DETAILLE) {
                foreach ($additionalImages as $extraFile) {
                    $path = $this->coverImageStorage->store($extraFile, CoverImageStorageService::DIRECTORY_ANNONCES);
                    $storedGalleryPaths[] = $path;
                    $uploadedPaths[] = $path;
                }
            }

            $annonce = DB::transaction(function () use (
                $author,
                $data,
                $type,
                $preparedContent,
                $storedCoverPath,
                $storedGalleryPaths,
            ): Annonce {
                $created = Annonce::query()->create([
                    'titre' => trim((string) $data['titre']),
                    'type_publication' => $type,
                    'categorie' => trim((string) $data['categorie']),
                    'resume' => trim((string) $data['resume']),
                    'image_path' => $storedCoverPath,
                    'contenu' => $preparedContent,
                    'date_publication' => now(),
                    'utilisateur_id' => $author->id,
                ]);

                foreach ($storedGalleryPaths as $index => $galleryPath) {
                    AnnonceImage::query()->create([
                        'annonce_id' => $created->id,
                        'image_path' => $galleryPath,
                        'ordre' => $index + 1,
                    ]);
                }

                return $created;
            });
        } catch (\Throwable $e) {
            foreach ($uploadedPaths as $orphanPath) {
                $this->coverImageStorage->delete($orphanPath);
            }
            throw $e;
        }

        return $annonce->load(['utilisateur', 'images']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $additionalImages
     * @param  list<int>  $removeImageIds
     */
    public function update(
        Annonce $annonce,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
        array $additionalImages = [],
        array $removeImageIds = [],
    ): Annonce {
        $type = TypePublication::from((string) ($data['type_publication'] ?? $annonce->resolvedType()->value));
        $preparedContent = $this->prepareContentForStorage($type, (string) $data['contenu']);

        $uploadedPaths = [];
        $newCoverPath = null;
        $newGalleryPaths = [];
        $pathsToDeleteAfterCommit = [];

        try {
            if ($image !== null) {
                $newCoverPath = $this->coverImageStorage->store($image, CoverImageStorageService::DIRECTORY_ANNONCES);
                $uploadedPaths[] = $newCoverPath;
            }

            if ($type === TypePublication::ARTICLE_DETAILLE) {
                foreach ($additionalImages as $extraFile) {
                    $path = $this->coverImageStorage->store($extraFile, CoverImageStorageService::DIRECTORY_ANNONCES);
                    $newGalleryPaths[] = $path;
                    $uploadedPaths[] = $path;
                }
            }

            $updated = DB::transaction(function () use (
                $annonce,
                $data,
                $type,
                $preparedContent,
                $newCoverPath,
                $removeImage,
                $newGalleryPaths,
                $removeImageIds,
                &$pathsToDeleteAfterCommit,
            ): Annonce {
                /** @var Annonce $locked */
                $locked = Annonce::query()
                    ->whereKey($annonce->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $previousCoverPath = $locked->image_path;
                if ($newCoverPath !== null) {
                    $nextCoverPath = $newCoverPath;
                } elseif ($removeImage) {
                    $nextCoverPath = null;
                } else {
                    $nextCoverPath = $previousCoverPath;
                }

                if ($previousCoverPath !== null && $previousCoverPath !== $nextCoverPath) {
                    $pathsToDeleteAfterCommit[] = $previousCoverPath;
                }

                // Gestion cohérente des images supplémentaires selon le type
                if ($type === TypePublication::ANNONCE_COURTE) {
                    // Une annonce courte ne conserve aucune image supplémentaire
                    $existingGallery = AnnonceImage::query()
                        ->where('annonce_id', $locked->id)
                        ->get();
                    foreach ($existingGallery as $img) {
                        $pathsToDeleteAfterCommit[] = $img->image_path;
                    }
                    AnnonceImage::query()->where('annonce_id', $locked->id)->delete();
                } else {
                    if ($removeImageIds !== []) {
                        $toRemove = AnnonceImage::query()
                            ->where('annonce_id', $locked->id)
                            ->whereIn('id', $removeImageIds)
                            ->get();

                        foreach ($toRemove as $img) {
                            $pathsToDeleteAfterCommit[] = $img->image_path;
                        }

                        if ($toRemove->isNotEmpty()) {
                            AnnonceImage::query()
                                ->where('annonce_id', $locked->id)
                                ->whereIn('id', $toRemove->pluck('id')->all())
                                ->delete();
                        }
                    }

                    $remainingCount = AnnonceImage::query()
                        ->where('annonce_id', $locked->id)
                        ->count();

                    if (($remainingCount + count($newGalleryPaths)) > Annonce::MAX_ADDITIONAL_IMAGES) {
                        throw new BusinessRuleException(
                            message: 'Un article détaillé ne peut pas contenir plus de '.Annonce::MAX_ADDITIONAL_IMAGES.' images supplémentaires.',
                            errorCode: 'TOO_MANY_ADDITIONAL_IMAGES',
                            statusCode: 422,
                            field: 'images_supplementaires',
                        );
                    }

                    $maxOrder = (int) (AnnonceImage::query()
                        ->where('annonce_id', $locked->id)
                        ->max('ordre') ?? 0);

                    foreach ($newGalleryPaths as $offset => $galleryPath) {
                        AnnonceImage::query()->create([
                            'annonce_id' => $locked->id,
                            'image_path' => $galleryPath,
                            'ordre' => $maxOrder + $offset + 1,
                        ]);
                    }
                }

                // date_publication et utilisateur_id restent strictement immuables après création
                $locked->fill([
                    'titre' => trim((string) $data['titre']),
                    'type_publication' => $type,
                    'categorie' => trim((string) $data['categorie']),
                    'resume' => trim((string) $data['resume']),
                    'image_path' => $nextCoverPath,
                    'contenu' => $preparedContent,
                ]);
                $locked->save();

                return $locked->fresh(['utilisateur', 'images']);
            });
        } catch (\Throwable $e) {
            foreach ($uploadedPaths as $orphanPath) {
                $this->coverImageStorage->delete($orphanPath);
            }
            throw $e;
        }

        foreach (array_unique($pathsToDeleteAfterCommit) as $obsoletePath) {
            $this->coverImageStorage->delete($obsoletePath);
        }

        return $updated;
    }

    public function delete(Annonce $annonce): void
    {
        $pathsToDelete = [];

        DB::transaction(function () use ($annonce, &$pathsToDelete): void {
            /** @var Annonce $locked */
            $locked = Annonce::query()
                ->with('images')
                ->whereKey($annonce->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->image_path !== null) {
                $pathsToDelete[] = $locked->image_path;
            }

            foreach ($locked->images as $extraImage) {
                $pathsToDelete[] = $extraImage->image_path;
            }

            $locked->delete();
        });

        foreach (array_unique($pathsToDelete) as $path) {
            $this->coverImageStorage->delete($path);
        }
    }

    /**
     * Prépare et assainit le contenu selon le type de publication :
     * - ARTICLE_DETAILLE : assainissement HTML strict par liste blanche.
     * - ANNONCE_COURTE : texte brut propre (aucune balise HTML exécutable).
     */
    private function prepareContentForStorage(TypePublication $type, string $rawContent): string
    {
        if (HtmlContentSanitizer::containsDangerousMarkup($rawContent)) {
            throw new BusinessRuleException(
                message: 'Le contenu contient des éléments HTML ou des liens non autorisés.',
                errorCode: 'UNSAFE_HTML_CONTENT',
                statusCode: 422,
                field: 'contenu',
            );
        }

        if ($type === TypePublication::ARTICLE_DETAILLE) {
            $sanitized = HtmlContentSanitizer::sanitize($rawContent);
            if (HtmlContentSanitizer::plainTextLength($sanitized) < 1) {
                throw new BusinessRuleException(
                    message: 'Le contenu détaillé de l’article ne peut pas être vide.',
                    errorCode: 'EMPTY_ARTICLE_CONTENT',
                    statusCode: 422,
                    field: 'contenu',
                );
            }

            return $sanitized;
        }

        return trim(strip_tags($rawContent));
    }
}
