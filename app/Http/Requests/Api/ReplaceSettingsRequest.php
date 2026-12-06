<?php

namespace App\Http\Requests\Api;

use App\Domain\Accounts\SettingsRules;
use App\Http\Requests\ContractRequest;
use Illuminate\Validation\Validator;

class ReplaceSettingsRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'Settings';
    }

    protected function afterContract(Validator $validator): void
    {
        $message = $this->container->make(SettingsRules::class)->timezoneError($this->validated('timezone'));

        if ($message !== null) {
            $validator->errors()->add('timezone', $message);
        }
    }
}
