<?php

namespace App\Http\Requests\Evenement;

use App\Models\Evenement;
use App\Services\CoverImageStorageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEvenementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['publier', 'supprimer_image'] as $boolField) {
            if ($this->has($boolField)) {
                $raw = $this->input($boolField);
                if (is_string($raw)) {
                    $normalized = strtolower(trim($raw));
                    if ($normalized === 'true') {
                        $this->merge([$boolField => true]);
                    } elseif ($normalized === 'false') {
                        $this->merge([$boolField => false]);
                    }
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'publier' => ['sometimes', 'boolean'],
            'titre' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'date_evenement' => ['sometimes', 'nullable', 'date'],
            'lieu' => ['sometimes', 'nullable', 'string', 'max:255'],
            'categorie' => ['sometimes', 'nullable', 'string', Rule::in(Evenement::ALLOWED_CATEGORIES)],
            'capacite_max' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'tarif' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99', 'regex:/^\d+(?:\.\d{1,2})?$/'],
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
            'titre.required' => 'Le titre de l’événement est obligatoire.',
            'categorie.in' => 'La catégorie sélectionnée est invalide.',
            'capacite_max.min' => 'La capacité maximale doit être supérieure ou égale à 1.',
            'tarif.min' => 'Le tarif doit être supérieur ou égal à 0 €.',
            'tarif.regex' => 'Le tarif doit comporter au maximum 2 décimales.',
        ], CoverImageStorageService::validationMessages());
    }
}
