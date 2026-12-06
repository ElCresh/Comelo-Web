<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\ContractRequest;

class MembershipUpdateRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'MembershipUpdate';
    }
}
