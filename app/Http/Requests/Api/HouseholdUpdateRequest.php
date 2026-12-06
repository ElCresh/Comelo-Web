<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\ContractRequest;

/** Rename: owner only. */
class HouseholdUpdateRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'HouseholdUpdate';
    }

    public function authorize(): bool
    {
        return $this->route('householdId')->pivot->role === 'owner';
    }
}
