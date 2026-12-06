<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\ContractRequest;

class RegisterRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'RegisterRequest';
    }
}
