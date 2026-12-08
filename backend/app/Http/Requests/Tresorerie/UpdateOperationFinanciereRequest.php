<?php

namespace App\Http\Requests\Tresorerie;

class UpdateOperationFinanciereRequest extends StoreOperationFinanciereRequest
{
    // Mêmes règles strictes de validation et normalisation que la création ;
    // utilisateur_id n'est jamais accepté ni modifié.
}
