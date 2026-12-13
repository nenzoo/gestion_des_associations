<?php

namespace App\Http\Requests\Annonce;

use App\Enums\TypePublication;
use App\Models\Annonce;
use App\Services\CoverImageStorageService;
use App\Services\HtmlContentSanitizer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAnnonceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawType = $this->input('type_publication');
        $normalizedType = is_string($rawType) && trim($rawType) !== ''
            ? mb_strtoupper(trim($rawType))
            : TypePublication::ANNONCE_COURTE->value;

        $this->merge([
            'type_publication' => $normalizedType,
            'titre' => is_string($this->input('titre')) ? trim($this->input('titre')) : $this->input('titre'),
            'categorie' => is_string($this->input('categorie')) ? trim($this->input('categorie')) : $this->input('categorie'),
            'resume' => is_string($this->input('resume')) ? trim($this->input('resume')) : $this->input('resume'),
            'contenu' => is_string($this->input('contenu')) ? trim($this->input('contenu')) : $this->input('contenu'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isDetailed = $this->input('type_publication') === TypePublication::ARTICLE_DETAILLE->value;

        return [
            'type_publication' => [
                'required',
                'string',
                Rule::in([
                    TypePublication::ANNONCE_COURTE->value,
                    TypePublication::ARTICLE_DETAILLE->value,
                ]),
            ],
            'titre' => ['required', 'string', 'min:3', 'max:255'],
            'categorie' => ['required', 'string', Rule::in(Annonce::ALLOWED_CATEGORIES)],
            'resume' => ['required', 'string', 'min:3', 'max:320'],
            'contenu' => [
                'required',
                'string',
                $isDetailed ? 'max:50000' : 'max:5000',
                function (string $attribute, mixed $value, Closure $fail) use ($isDetailed): void {
                    if (! is_string($value)) {
                        return;
                    }

                    if (HtmlContentSanitizer::containsDangerousMarkup($value)) {
                        $fail('Le contenu contient des éléments HTML ou des liens non autorisés pour des raisons de sécurité.');

                        return;
                    }

                    if ($isDetailed) {
                        if (HtmlContentSanitizer::plainTextLength($value) < 1) {
                            $fail('Le contenu détaillé de l’article ne peut pas être vide.');
                        }
                    } elseif (trim($value) === '') {
                        $fail('Le contenu court de l’annonce est obligatoire.');
                    }
                },
            ],
            'image' => CoverImageStorageService::validationRules(),
            'images_supplementaires' => [
                'nullable',
                'array',
                'max:'.Annonce::MAX_ADDITIONAL_IMAGES,
                function (string $attribute, mixed $value, Closure $fail) use ($isDetailed): void {
                    if (! $isDetailed && is_array($value) && count($value) > 0) {
                        $fail('Les images supplémentaires sont réservées aux articles détaillés.');
                    }
                },
            ],
            'images_supplementaires.*' => CoverImageStorageService::validationRules(),
            'image_path' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge([
            'type_publication.in' => 'Le type de publication doit être ANNONCE_COURTE ou ARTICLE_DETAILLE.',
            'titre.required' => 'Le titre de la publication est obligatoire.',
            'titre.min' => 'Le titre doit contenir au moins 3 caractères.',
            'titre.max' => 'Le titre ne peut pas dépasser 255 caractères.',
            'categorie.required' => 'La catégorie est obligatoire.',
            'categorie.in' => 'La catégorie sélectionnée est invalide.',
            'resume.required' => 'Le résumé de la publication est obligatoire.',
            'resume.min' => 'Le résumé doit contenir au moins 3 caractères.',
            'resume.max' => 'Le résumé ne peut pas dépasser 320 caractères.',
            'contenu.required' => 'Le contenu de la publication est obligatoire.',
            'contenu.max' => 'Le contenu dépasse la longueur maximale autorisée.',
            'images_supplementaires.array' => 'Les images supplémentaires doivent être envoyées sous forme de liste.',
            'images_supplementaires.max' => 'Vous ne pouvez pas joindre plus de '.Annonce::MAX_ADDITIONAL_IMAGES.' images supplémentaires.',
            'images_supplementaires.*.mimes' => 'Formats d’image autorisés : JPEG, JPG, PNG ou WebP uniquement.',
            'images_supplementaires.*.mimetypes' => 'Chaque image supplémentaire doit être une image JPEG, PNG ou WebP valide.',
            'images_supplementaires.*.max' => 'Chaque image supplémentaire ne doit pas dépasser 2 Mo.',
        ], CoverImageStorageService::validationMessages());
    }
}
