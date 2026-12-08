<?php

namespace App\Http\Requests\Membre;

use Illuminate\Foundation\Http\FormRequest;

class RevokeMembreRequest extends FormRequest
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
            'motif_revocation' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motif_revocation.required' => 'Le motif de la révocation est obligatoire.',
            'motif_revocation.min' => 'Le motif de la révocation doit contenir au moins 3 caractères.',
        ];
    }
}
