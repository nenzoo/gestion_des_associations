<?php

namespace App\Http\Requests\Annonce;

class UpdateAnnonceRequest extends StoreAnnonceRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $merged = [];

        if ($this->has('supprimer_image')) {
            $raw = $this->input('supprimer_image');
            if (is_string($raw)) {
                $normalized = strtolower(trim($raw));
                if ($normalized === 'true') {
                    $merged['supprimer_image'] = true;
                } elseif ($normalized === 'false') {
                    $merged['supprimer_image'] = false;
                }
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'supprimer_image' => ['sometimes', 'boolean'],
            'supprimer_images_ids' => ['sometimes', 'array'],
            'supprimer_images_ids.*' => ['integer', 'min:1'],
        ]);
    }
}
