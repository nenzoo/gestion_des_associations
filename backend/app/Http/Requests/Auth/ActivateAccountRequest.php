<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ActivateAccountRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => [
                'required',
                'string',
                'min:12',
                'max:255',
                'regex:/[A-ZÀ-ÖØ-Þ]/u',
                'regex:/\d/',
                'confirmed',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'L’adresse e-mail est obligatoire.',
            'email.email' => 'Merci de saisir une adresse e-mail valide.',
            'token.required' => 'Le jeton d’activation est manquant.',
            'password.required' => 'Le nouveau mot de passe est obligatoire.',
            'password.min' => '12 caractères minimum, une majuscule et un chiffre.',
            'password.regex' => '12 caractères minimum, une majuscule et un chiffre.',
            'password.confirmed' => 'Les mots de passe ne correspondent pas.',
        ];
    }
}
