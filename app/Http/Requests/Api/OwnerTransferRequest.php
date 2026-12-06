<?php

namespace App\Http\Requests\Api;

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
        return $this->route('householdId')->pivot->role === 'owner';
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
            $validator->errors()->add('user_id', __('entro.households.not_a_member'));
        }
    }
}
