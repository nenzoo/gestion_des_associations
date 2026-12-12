<?php

namespace App\Http\Requests\Annonce;

use App\Models\Annonce;
use App\Services\CoverImageStorageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAnnonceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [
            'titre' => is_string($this->input('titre')) ? trim($this->input('titre')) : $this->input('titre'),
            'categorie' => is_string($this->input('categorie')) ? trim($this->input('categorie')) : $this->input('categorie'),
            'contenu' => is_string($this->input('contenu')) ? trim($this->input('contenu')) : $this->input('contenu'),
        ];

        if ($this->has('supprimer_image')) {
            $raw = $this->input('supprimer_image');
            if (is_string($raw)) {
                $normalized = strtolower(trim($raw));
                if ($normalized === 'true') {
                    $merged['supprimer_image'] = true;
                } elseif ($normalized === 'false') {
                    $merged['supprimer_image'] = false;
                }
            }
        }

        $this->merge($merged);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'titre' => ['required', 'string', 'min:3', 'max:255'],
            'categorie' => ['required', 'string', Rule::in(Annonce::ALLOWED_CATEGORIES)],
            'contenu' => ['required', 'string', 'min:10', 'max:5000'],
            'image' => CoverImageStorageService::validationRules(),
            'supprimer_image' => ['sometimes', 'boolean'],
            'image_path' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge([
            'titre.required' => 'Le titre de l’annonce est obligatoire.',
            'titre.min' => 'Le titre de l’annonce doit contenir au moins 3 caractères.',
            'titre.max' => 'Le titre de l’annonce ne peut pas dépasser 255 caractères.',
            'categorie.required' => 'La catégorie de l’annonce est obligatoire.',
            'categorie.in' => 'La catégorie d’annonce sélectionnée est invalide.',
            'contenu.required' => 'Le contenu de l’annonce est obligatoire.',
            'contenu.min' => 'Le contenu de l’annonce doit contenir au moins 10 caractères.',
            'contenu.max' => 'Le contenu de l’annonce ne peut pas dépasser 5000 caractères.',
        ], CoverImageStorageService::validationMessages());
    }
}
