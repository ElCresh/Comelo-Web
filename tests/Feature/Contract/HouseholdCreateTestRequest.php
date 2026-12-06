<?php

namespace Tests\Feature\Contract;

use App\Http\Requests\ContractRequest;

class HouseholdCreateTestRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'HouseholdCreate';
    }
}
