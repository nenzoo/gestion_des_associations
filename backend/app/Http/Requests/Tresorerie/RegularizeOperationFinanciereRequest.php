<?php

namespace App\Http\Requests\Tresorerie;

use App\Enums\TypeOperation;
use App\Models\OperationFinanciere;
use App\Services\TresorerieService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegularizeOperationFinanciereRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawType = $this->input('type_operation');
        $rawNote = $this->input('note');
        $rawJustificatif = $this->input('justificatif');
        $rawMotif = $this->input('motif_regularisation');

        $this->merge([
            'type_operation' => is_string($rawType) ? mb_strtoupper(trim($rawType)) : $rawType,
            'description' => is_string($this->input('description')) ? trim($this->input('description')) : $this->input('description'),
            'categorie' => is_string($this->input('categorie')) ? trim($this->input('categorie')) : $this->input('categorie'),
            'montant' => TresorerieService::normalizeAmountInput($this->input('montant')),
            'motif_regularisation' => is_string($rawMotif) ? trim($rawMotif) : $rawMotif,
            'note' => is_string($rawNote) && trim($rawNote) !== '' ? trim($rawNote) : null,
            'justificatif' => is_string($rawJustificatif) && trim($rawJustificatif) !== '' ? trim($rawJustificatif) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type_operation' => [
                'required',
                'string',
                Rule::in([TypeOperation::RECETTE->value, TypeOperation::DEPENSE->value]),
            ],
            'description' => ['required', 'string', 'min:3', 'max:255'],
            'categorie' => ['required', 'string', Rule::in(OperationFinanciere::ALLOWED_CATEGORIES)],
            'montant' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $matches)) {
                        $fail('Le montant doit être une valeur décimale positive valide avec au maximum 2 décimales (ex: 120 ou 45.50).');

                        return;
                    }

                    $units = ltrim($matches[1], '0');
                    if (strlen($units) > 8) {
                        $fail('Le montant dépasse la limite autorisée (99 999 999,99 DH).');

                        return;
                    }

                    $cents = TresorerieService::decimalStringToCents($value);
                    if ($cents < 1) {
                        $fail('Le montant doit être strictement supérieur à 0 DH.');

                        return;
                    }

                    if ($cents > TresorerieService::MAX_AMOUNT_CENTS) {
                        $fail('Le montant dépasse la limite autorisée (99 999 999,99 DH).');
                    }
                },
            ],
            'motif_regularisation' => ['required', 'string', 'min:5', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
            'justificatif' => [
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if (! is_string($value)) {
                        $fail('Le nom du justificatif est invalide.');

                        return;
                    }

                    if (
                        str_contains($value, '/')
                        || str_contains($value, '\\')
                        || str_contains($value, '..')
                        || ! preg_match('/^[^\/\\\\]+\.pdf$/i', $value)
                    ) {
                        $fail('Le justificatif doit être un nom de fichier PDF valide (ex: facture-2026.pdf).');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type_operation.required' => 'Le type d’opération (Recette ou Dépense) est obligatoire.',
            'type_operation.in' => 'Le type d’opération doit être RECETTE ou DEPENSE.',
            'description.required' => 'Le libellé de la régularisation est obligatoire.',
            'description.min' => 'Le libellé doit contenir au moins 3 caractères.',
            'description.max' => 'Le libellé ne peut pas dépasser 255 caractères.',
            'categorie.required' => 'La catégorie est obligatoire.',
            'categorie.in' => 'La catégorie sélectionnée est invalide.',
            'montant.required' => 'Le montant est obligatoire.',
            'motif_regularisation.required' => 'Le motif de régularisation est obligatoire.',
            'motif_regularisation.min' => 'Le motif de régularisation doit contenir au moins 5 caractères.',
            'motif_regularisation.max' => 'Le motif de régularisation ne peut pas dépasser 1000 caractères.',
            'note.max' => 'La note ne peut pas dépasser 1000 caractères.',
            'justificatif.max' => 'Le nom du justificatif ne peut pas dépasser 255 caractères.',
        ];
    }
}
