<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\ContractRequest;
use DateTimeZone;
use Illuminate\Validation\Validator;

class ReplaceSettingsRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'Settings';
    }

    protected function afterContract(Validator $validator): void
    {
        if (! in_array($this->validated('timezone'), DateTimeZone::listIdentifiers(DateTimeZone::ALL), true)) {
            $validator->errors()->add('timezone', __('validation.timezone', ['attribute' => 'timezone']));
        }
    }
}
