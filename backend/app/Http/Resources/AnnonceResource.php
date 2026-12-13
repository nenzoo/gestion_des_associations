<?php

namespace App\Http\Resources;

use App\Enums\TypePublication;
use App\Models\Annonce;
use App\Models\AnnonceImage;
use App\Services\CoverImageStorageService;
use App\Services\HtmlContentSanitizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * @mixin Annonce
 */
class AnnonceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $storage = app(CoverImageStorageService::class);
        $type = $this->resolvedType();

        $auteur = $this->whenLoaded('utilisateur', function () {
            if ($this->utilisateur === null) {
                return null;
            }

            return [
                'id' => $this->utilisateur->id,
                'nom' => $this->utilisateur->nom,
                'prenom' => $this->utilisateur->prenom,
                'nom_complet' => trim($this->utilisateur->prenom.' '.$this->utilisateur->nom),
                'role' => $this->utilisateur->role->value,
            ];
        });

        $imagesSupplementaires = $this->whenLoaded('images', function () use ($storage) {
            return $this->images
                ->map(fn (AnnonceImage $img): array => [
                    'id' => $img->id,
                    'image_url' => $storage->publicUrl($img->image_path),
                    'legende' => $img->legende ?? '',
                    'ordre' => $img->ordre,
                ])
                ->values()
                ->all();
        }, []);

        $rawContent = (string) $this->contenu;
        $safeContent = $type === TypePublication::ARTICLE_DETAILLE
            ? HtmlContentSanitizer::sanitize($rawContent)
            : $rawContent;

        $resume = is_string($this->resume) && trim($this->resume) !== ''
            ? trim($this->resume)
            : Str::limit(
                trim(preg_replace('/\s+/u', ' ', strip_tags($rawContent)) ?? ''),
                220,
                '…'
            );

        return [
            'id' => $this->id,
            'type_publication' => $type->value,
            'type_label' => $type->label(),
            'titre' => $this->titre,
            'resume' => $resume,
            'categorie' => $this->categorie,
            'image_path' => $this->image_path,
            'image_url' => $this->image_path !== null
                ? $storage->publicUrl($this->image_path)
                : null,
            'contenu' => $safeContent,
            'images_supplementaires' => $imagesSupplementaires,
            'date_publication' => $this->date_publication?->toIso8601String(),
            'utilisateur_id' => $this->utilisateur_id,
            'auteur' => $auteur,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
