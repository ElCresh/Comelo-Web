<?php

namespace App\Concerns;

use App\Domain\Contract\ContractValidator;

trait ValidatesHouseholdName
{
    /**
     * Checks the name against a household schema of the contract ("HouseholdCreate" or
     * "HouseholdUpdate") and puts the message on the name field when it is not valid.
     */
    protected function householdNameIsValid(ContractValidator $contract, string $schema, string $name): bool
    {
        $this->resetErrorBag();

        $result = $contract->validate(['name' => $name], $schema);

        if (! $result->valid) {
            $this->addError('name', $result->errors['name'][0] ?? __('The name is not valid.'));
        }

        return $result->valid;
    }
}
