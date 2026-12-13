<?php

namespace App\Http\Requests\Tresorerie;

class UpdateOperationFinanciereRequest extends StoreOperationFinanciereRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        // Sur une modification, le contrôle de verrouillage journalier (403 OPERATION_LOCKED)
        // doit s'exécuter avant le refus d'altération de date (422 OPERATION_DATE_IMMUTABLE)
        // dans TresorerieService::update().
        $rules['date_operation'] = ['required', 'date_format:Y-m-d'];

        return $rules;
    }
}
