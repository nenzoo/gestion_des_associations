<?php

namespace App\Http\Requests\Tresorerie;

use App\Enums\TypeOperation;
use App\Models\OperationFinanciere;
use App\Services\TresorerieService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOperationFinanciereRequest extends FormRequest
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
        $rawDate = $this->input('date_operation');

        $this->merge([
            'type_operation' => is_string($rawType) ? mb_strtoupper(trim($rawType)) : $rawType,
            'description' => is_string($this->input('description')) ? trim($this->input('description')) : $this->input('description'),
            'categorie' => is_string($this->input('categorie')) ? trim($this->input('categorie')) : $this->input('categorie'),
            'montant' => TresorerieService::normalizeAmountInput($this->input('montant')),
            'date_operation' => is_string($rawDate) ? trim($rawDate) : $rawDate,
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
            'date_operation' => [
                'required',
                'date_format:Y-m-d',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $today = TresorerieService::todayAccountingDate();
                    if ($value < $today) {
                        $fail("Impossible d’antidater une opération : la date doit correspondre à la journée comptable en cours ({$today}, Africa/Casablanca).");

                        return;
                    }

                    if ($value > $today) {
                        $fail("Impossible de postdater une opération : la date doit correspondre à la journée comptable en cours ({$today}, Africa/Casablanca).");
                    }
                },
            ],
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
            'description.required' => 'Le libellé de la transaction est obligatoire.',
            'description.min' => 'Le libellé de la transaction doit contenir au moins 3 caractères.',
            'description.max' => 'Le libellé de la transaction ne peut pas dépasser 255 caractères.',
            'categorie.required' => 'La catégorie de l’opération est obligatoire.',
            'categorie.in' => 'La catégorie sélectionnée est invalide.',
            'montant.required' => 'Le montant est obligatoire.',
            'date_operation.required' => 'La date de l’opération est obligatoire.',
            'date_operation.date_format' => 'La date de l’opération doit être au format YYYY-MM-DD.',
            'note.max' => 'La note ne peut pas dépasser 1000 caractères.',
            'justificatif.max' => 'Le nom du justificatif ne peut pas dépasser 255 caractères.',
        ];
    }
}
