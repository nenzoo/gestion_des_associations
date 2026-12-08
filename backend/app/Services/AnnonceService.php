<?php

namespace App\Services;

use App\Models\Annonce;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Collection;

class AnnonceService
{
    public const MAX_PUBLIC_LIMIT = 50;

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
    public function create(Utilisateur $author, array $data): Annonce
    {
        $annonce = Annonce::query()->create([
            'titre' => trim((string) $data['titre']),
            'categorie' => trim((string) $data['categorie']),
            'contenu' => trim((string) $data['contenu']),
            'date_publication' => now(),
            'utilisateur_id' => $author->id,
        ]);

        return $annonce->load('utilisateur');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Annonce $annonce, array $data): Annonce
    {
        // date_publication et utilisateur_id sont strictement immuables après création
        $annonce->fill([
            'titre' => trim((string) $data['titre']),
            'categorie' => trim((string) $data['categorie']),
            'contenu' => trim((string) $data['contenu']),
        ]);
        $annonce->save();

        return $annonce->fresh(['utilisateur']);
    }

    public function delete(Annonce $annonce): void
    {
        $annonce->delete();
    }
}
