<?php

namespace App\Http\Requests\Api;

use App\Domain\Households\RequireOwner;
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
        // Runs before validation, so a non-owner gets 403 whatever the body.
        app(RequireOwner::class)($this->route('householdId'), $this->user());

        return true;
    }
}
