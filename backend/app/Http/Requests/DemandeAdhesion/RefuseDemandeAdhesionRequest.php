<?php

namespace App\Http\Requests\DemandeAdhesion;

use Illuminate\Foundation\Http\FormRequest;

class RefuseDemandeAdhesionRequest extends FormRequest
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
            'motif' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motif.required' => 'Le motif du refus est obligatoire.',
            'motif.min' => 'Le motif du refus doit contenir au moins 3 caractères.',
        ];
    }
}
