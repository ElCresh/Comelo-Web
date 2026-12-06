<?php

namespace App\Domain\Households;

use App\Models\Household;

class RenameHousehold
{
    public function __invoke(Household $household, string $name): void
    {
        $household->forceFill(['name' => $name])->save();
    }
}
