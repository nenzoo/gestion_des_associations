<?php

namespace App\Http\Requests\Evenement;

use App\Enums\StatutEvenement;
use App\Models\Evenement;
use App\Services\CoverImageStorageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEvenementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('en_brouillon')) {
            $raw = $this->input('en_brouillon');
            if (is_string($raw)) {
                $normalized = strtolower(trim($raw));
                if ($normalized === 'true') {
                    $this->merge(['en_brouillon' => true]);
                } elseif ($normalized === 'false') {
                    $this->merge(['en_brouillon' => false]);
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isDraft = $this->input('statut') === StatutEvenement::BROUILLON->value
            || $this->boolean('en_brouillon');

        $imageRules = [
            'image' => CoverImageStorageService::validationRules(),
            'image_path' => ['prohibited'],
        ];

        if ($isDraft) {
            return array_merge([
                'statut' => ['sometimes', Rule::in([StatutEvenement::BROUILLON->value, StatutEvenement::A_VENIR->value])],
                'en_brouillon' => ['sometimes', 'boolean'],
                'titre' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:5000'],
                'date_evenement' => ['nullable', 'date'],
                'lieu' => ['nullable', 'string', 'max:255'],
                'categorie' => ['nullable', 'string', Rule::in(Evenement::ALLOWED_CATEGORIES)],
                'capacite_max' => ['nullable', 'integer', 'min:1', 'max:100000'],
                'tarif' => ['nullable', 'numeric', 'min:0', 'max:999999.99', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            ], $imageRules);
        }

        return array_merge([
            'statut' => ['sometimes', Rule::in([StatutEvenement::A_VENIR->value, StatutEvenement::BROUILLON->value])],
            'en_brouillon' => ['sometimes', 'boolean'],
            'titre' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'date_evenement' => ['required', 'date', 'after:now'],
            'lieu' => ['required', 'string', 'max:255'],
            'categorie' => ['required', 'string', Rule::in(Evenement::ALLOWED_CATEGORIES)],
            'capacite_max' => ['required', 'integer', 'min:1', 'max:100000'],
            'tarif' => ['required', 'numeric', 'min:0', 'max:999999.99', 'regex:/^\d+(?:\.\d{1,2})?$/'],
        ], $imageRules);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge([
            'titre.required' => 'Le titre de l’événement est obligatoire.',
            'description.required' => 'La description est obligatoire pour publier l’événement.',
            'date_evenement.required' => 'La date de l’événement est obligatoire.',
            'date_evenement.after' => 'La date d’un événement publié doit être strictement postérieure à la date actuelle.',
            'lieu.required' => 'Le lieu de l’événement est obligatoire.',
            'categorie.required' => 'La catégorie de l’événement est obligatoire.',
            'categorie.in' => 'La catégorie sélectionnée est invalide.',
            'capacite_max.required' => 'La capacité maximale est obligatoire.',
            'capacite_max.min' => 'La capacité maximale doit être supérieure ou égale à 1.',
            'tarif.min' => 'Le tarif doit être supérieur ou égal à 0 €.',
            'tarif.regex' => 'Le tarif doit comporter au maximum 2 décimales.',
        ], CoverImageStorageService::validationMessages());
    }
}
