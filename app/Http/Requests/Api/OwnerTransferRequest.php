<?php

namespace App\Http\Requests\Api;

use App\Domain\Households\RequireOwner;
use App\Http\Requests\ContractRequest;
use Illuminate\Validation\Validator;

/** Ownership transfer: owner only, to an existing member. */
class OwnerTransferRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'OwnerTransfer';
    }

    public function authorize(): bool
    {
        // Runs before validation, so a non-owner gets 403 whatever the body.
        app(RequireOwner::class)($this->route('householdId'), $this->user());

        return true;
    }

    protected function afterContract(Validator $validator): void
    {
        // An integer beyond 64 bits passes the schema but is decoded as a float, which no
        // id column can hold.
        if (! is_int($this->validated('user_id'))) {
            $validator->errors()->add('user_id', __('contract.type.integer', ['attribute' => 'user id']));

            return;
        }

        $isMember = $this->route('householdId')->members()->whereKey($this->validated('user_id'))->exists();

        if (! $isMember) {
            $validator->errors()->add('user_id', __('comelo.households.not_a_member'));
        }
    }
}
