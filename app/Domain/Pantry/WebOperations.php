<?php

namespace App\Domain\Pantry;

use App\Domain\Contract\ContractValidator;
use App\Domain\Households\HouseholdFor;
use App\Domain\Sync\SyncHousehold;
use App\Models\Household;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use stdClass;

/**
 * Applies the operations of a web action as a small sync batch: same household lock,
 * operation log and Open Food Facts completion as a device sync.
 */
class WebOperations
{
    public function __construct(
        private readonly HouseholdFor $householdFor,
        private readonly ContractValidator $validator,
        private readonly SyncHousehold $sync,
    ) {}

    /**
     * A new id for an operation or for a row created by one (item_id, product_id, ...).
     */
    public static function newId(): string
    {
        return strtolower((string) Str::uuid7());
    }

    /**
     * Validates every operation against the contract and, only if all match, applies them in
     * order through the sync. Ids and occurred_at are generated here.
     *
     * @param  list<array{type: string, data: array<string, mixed>}>  $operations
     *
     * @throws ModelNotFoundException when the user is not a member of the household or it was deleted.
     */
    public function apply(Household $household, User $user, array $operations): WebResult
    {
        $household = ($this->householdFor)($user, $household->getKey());

        $occurredAt = Date::now()->utc()->toIso8601ZuluString();
        $envelopes = [];
        $invalid = [];

        foreach (array_values($operations) as $index => $operation) {
            $envelope = self::toJson([
                'id' => self::newId(),
                'type' => $operation['type'],
                'occurred_at' => $occurredAt,
                'data' => $operation['data'] === [] ? new stdClass : $operation['data'],
            ]);

            $result = $this->validator->validateOperation($envelope);

            if (! $result->valid) {
                $invalid[$index] = $result->errors;
            }

            $envelopes[] = $envelope;
        }

        if ($invalid !== []) {
            return WebResult::invalid($invalid);
        }

        if ($envelopes === []) {
            return new WebResult;
        }

        $response = ($this->sync)($household, $user, (int) $household->last_seq, $envelopes);

        return new WebResult($response['results']);
    }

    /**
     * The operation as decoded JSON, as the sync receives it from a device.
     *
     * @param  array<string, mixed>  $operation
     */
    private static function toJson(array $operation): stdClass
    {
        return json_decode(json_encode($operation, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), false, flags: JSON_THROW_ON_ERROR);
    }
}
