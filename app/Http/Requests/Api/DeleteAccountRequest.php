<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\ContractRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

class DeleteAccountRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'DeleteAccountRequest';
    }

    protected function afterContract(Validator $validator): void
    {
        if (! Hash::check($this->validated('password'), $this->user()->password)) {
            $validator->errors()->add('password', __('validation.current_password'));
        }
    }
}
