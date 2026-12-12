<?php

namespace App\Http\Requests\Bureau;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignBureauRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawRole = $this->input('role');
        if (is_string($rawRole)) {
            $this->merge([
                'role' => mb_strtoupper(trim($rawRole)),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => [
                'required',
                'string',
                Rule::in([Role::SECRETAIRE->value, Role::TRESORIER->value]),
            ],
            'utilisateur_id' => ['required', 'integer', 'min:1'],
            'statut_adhesion' => ['prohibited'],
            'compte_actif' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.required' => 'Le poste du bureau (Secrétaire ou Trésorier) est obligatoire.',
            'role.in' => 'Seuls les postes SECRETAIRE et TRESORIER peuvent être attribués par la Présidente.',
            'utilisateur_id.required' => 'Veuillez sélectionner un membre étudiant actif.',
            'utilisateur_id.integer' => 'L’identifiant du membre sélectionné est invalide.',
        ];
    }
}
