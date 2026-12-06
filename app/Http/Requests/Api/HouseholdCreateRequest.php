<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\ContractRequest;

class HouseholdCreateRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'HouseholdCreate';
    }
}
