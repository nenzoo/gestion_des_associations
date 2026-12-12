<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ChangePresidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nouveau_president_id' => ['required', 'integer', 'min:1'],
            'role' => ['prohibited'],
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
            'nouveau_president_id.required' => 'Veuillez sélectionner le membre qui deviendra Présidente.',
            'nouveau_president_id.integer' => 'L’identifiant du membre sélectionné est invalide.',
            'role.prohibited' => 'Le rôle est géré automatiquement côté serveur.',
            'statut_adhesion.prohibited' => 'Le statut d’adhésion ne peut pas être modifié via cette action.',
            'compte_actif.prohibited' => 'L’état d’activation est géré automatiquement côté serveur.',
        ];
    }
}
