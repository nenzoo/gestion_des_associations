<?php

namespace App\Http\Requests\DemandeAdhesion;

use Illuminate\Foundation\Http\FormRequest;

class AcceptDemandeAdhesionRequest extends FormRequest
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
            'mot_de_passe' => ['sometimes', 'nullable', 'string', 'min:12', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mot_de_passe.min' => 'Le mot de passe initial doit contenir au moins 12 caractères.',
        ];
    }
}
