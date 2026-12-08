<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreInitialPresidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawTelephone = $this->input('telephone');
        $rawNumero = $this->input('numero_etudiant');

        $this->merge([
            'nom' => is_string($this->input('nom')) ? trim($this->input('nom')) : $this->input('nom'),
            'prenom' => is_string($this->input('prenom')) ? trim($this->input('prenom')) : $this->input('prenom'),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'telephone' => is_string($rawTelephone) && trim($rawTelephone) !== '' ? trim($rawTelephone) : null,
            'numero_etudiant' => is_string($rawNumero) && trim($rawNumero) !== '' ? trim($rawNumero) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'min:2', 'max:100'],
            'prenom' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'numero_etudiant' => ['nullable', 'string', 'max:20'],
            // Champs sensibles strictement interdits côté client
            'role' => ['prohibited'],
            'statut_adhesion' => ['prohibited'],
            'compte_actif' => ['prohibited'],
            'demande_adhesion_id' => ['prohibited'],
            'mot_de_passe' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nom.required' => 'Le nom de la Présidente est obligatoire.',
            'nom.min' => 'Le nom doit contenir au moins 2 caractères.',
            'prenom.required' => 'Le prénom de la Présidente est obligatoire.',
            'prenom.min' => 'Le prénom doit contenir au moins 2 caractères.',
            'email.required' => 'L’adresse e-mail est obligatoire.',
            'email.email' => 'L’adresse e-mail saisie est invalide.',
            'role.prohibited' => 'Le rôle est imposé côté serveur (PRESIDENT) et ne peut pas être choisi.',
            'statut_adhesion.prohibited' => 'Le statut d’adhésion est fixé automatiquement côté serveur.',
            'compte_actif.prohibited' => 'L’état du compte est fixé automatiquement côté serveur.',
            'demande_adhesion_id.prohibited' => 'Le compte initial de la Présidente n’est lié à aucune demande d’adhésion.',
            'mot_de_passe.prohibited' => 'Le mot de passe est défini uniquement par la Présidente via son lien d’activation.',
        ];
    }
}
