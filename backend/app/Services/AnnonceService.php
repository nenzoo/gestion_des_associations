<?php

namespace App\Services;

use App\Models\Annonce;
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
    ): Collection {
        $query = Annonce::query()
            ->with('utilisateur')
            ->orderByDesc('date_publication')
            ->orderByDesc('id');

        $cleanCategorie = trim((string) ($categorie ?? ''));
        if ($cleanCategorie !== '' && ! in_array(mb_strtoupper($cleanCategorie), ['ALL', 'TOUTES'], true)) {
            $query->where('categorie', $cleanCategorie);
        }

        $cleanSearch = trim((string) ($search ?? ''));
        if ($cleanSearch !== '') {
            $like = '%'.$cleanSearch.'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery
                    ->where('titre', 'like', $like)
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
     */
    public function create(Utilisateur $author, array $data, ?UploadedFile $image = null): Annonce
    {
        $storedImagePath = $image !== null
            ? $this->coverImageStorage->store($image, CoverImageStorageService::DIRECTORY_ANNONCES)
            : null;

        try {
            $annonce = Annonce::query()->create([
                'titre' => trim((string) $data['titre']),
                'categorie' => trim((string) $data['categorie']),
                'image_path' => $storedImagePath,
                'contenu' => trim((string) $data['contenu']),
                'date_publication' => now(),
                'utilisateur_id' => $author->id,
            ]);
        } catch (\Throwable $e) {
            if ($storedImagePath !== null) {
                $this->coverImageStorage->delete($storedImagePath);
            }
            throw $e;
        }

        return $annonce->load('utilisateur');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Annonce $annonce,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): Annonce {
        $newImagePath = $image !== null
            ? $this->coverImageStorage->store($image, CoverImageStorageService::DIRECTORY_ANNONCES)
            : null;

        $previousImagePath = null;
        $nextImagePath = null;

        try {
            $updated = DB::transaction(function () use (
                $annonce,
                $data,
                $newImagePath,
                $removeImage,
                &$previousImagePath,
                &$nextImagePath,
            ): Annonce {
                /** @var Annonce $locked */
                $locked = Annonce::query()
                    ->whereKey($annonce->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $previousImagePath = $locked->image_path;
                if ($newImagePath !== null) {
                    $nextImagePath = $newImagePath;
                } elseif ($removeImage) {
                    $nextImagePath = null;
                } else {
                    $nextImagePath = $previousImagePath;
                }

                // date_publication et utilisateur_id sont strictement immuables après création
                $locked->fill([
                    'titre' => trim((string) $data['titre']),
                    'categorie' => trim((string) $data['categorie']),
                    'image_path' => $nextImagePath,
                    'contenu' => trim((string) $data['contenu']),
                ]);
                $locked->save();

                return $locked->fresh(['utilisateur']);
            });
        } catch (\Throwable $e) {
            if ($newImagePath !== null) {
                $this->coverImageStorage->delete($newImagePath);
            }
            throw $e;
        }

        if ($previousImagePath !== null && $previousImagePath !== $nextImagePath) {
            $this->coverImageStorage->delete($previousImagePath);
        }

        return $updated;
    }

    public function delete(Annonce $annonce): void
    {
        $imagePathToDelete = null;

        DB::transaction(function () use ($annonce, &$imagePathToDelete): void {
            /** @var Annonce $locked */
            $locked = Annonce::query()
                ->whereKey($annonce->id)
                ->lockForUpdate()
                ->firstOrFail();

            $imagePathToDelete = $locked->image_path;
            $locked->delete();
        });

        if ($imagePathToDelete !== null) {
            $this->coverImageStorage->delete($imagePathToDelete);
        }
    }
}
