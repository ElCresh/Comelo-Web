<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\ContractRequest;
use stdClass;

/**
 * Validates only the envelope of a sync request; type and data of each operation are
 * checked one by one when it is applied.
 */
class SyncRequest extends ContractRequest
{
    protected function schema(): string
    {
        return 'SyncRequest';
    }

    public function cursor(): int
    {
        return (int) $this->body()->cursor;
    }

    /**
     * The operations as decoded JSON objects, so "data" is kept exactly as sent.
     *
     * @return list<stdClass>
     */
    public function operations(): array
    {
        return $this->body()->operations;
    }
}
