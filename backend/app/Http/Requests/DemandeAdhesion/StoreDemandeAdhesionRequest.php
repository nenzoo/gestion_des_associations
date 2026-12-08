<?php

namespace App\Http\Requests\DemandeAdhesion;

use Illuminate\Foundation\Http\FormRequest;

class StoreDemandeAdhesionRequest extends FormRequest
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
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'numero_etudiant' => ['required', 'string', 'regex:/^\d{8}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nom.required' => 'Le nom est obligatoire.',
            'prenom.required' => 'Le prénom est obligatoire.',
            'email.required' => 'L’adresse e-mail est obligatoire.',
            'email.email' => 'Merci de saisir une adresse e-mail valide.',
            'numero_etudiant.required' => 'Le numéro étudiant est obligatoire.',
            'numero_etudiant.regex' => 'Le numéro étudiant doit contenir exactement 8 chiffres.',
        ];
    }
}
