<?php

namespace App\Domain\Sync;

use App\Domain\Contract\ContractValidator;
use App\Domain\Sync\Operations\ItemAdd;
use App\Domain\Sync\Operations\ItemConsume;
use App\Domain\Sync\Operations\ItemDiscard;
use App\Domain\Sync\Operations\ItemMove;
use App\Domain\Sync\Operations\ItemOpen;
use App\Domain\Sync\Operations\ItemRemove;
use App\Domain\Sync\Operations\ItemSplit;
use App\Domain\Sync\Operations\ItemUpdate;
use App\Domain\Sync\Operations\OperationHandler;
use App\Domain\Sync\Operations\PlaceCreate;
use App\Domain\Sync\Operations\PlaceDelete;
use App\Domain\Sync\Operations\PlaceUpdate;
use App\Domain\Sync\Operations\ProductCreate;
use App\Domain\Sync\Operations\ProductUpdate;
use App\Models\Household;
use App\Models\Operation;
use App\Models\ProductAlias;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use stdClass;

/**
 * Applies one operation of a sync request: duplicate check, type and data, product aliases,
 * the rule of the type and the record in the operation log.
 *
 * Runs inside the sync transaction, under the household lock.
 */
class OperationApplier
{
    /**
     * Rule of each operation type.
     *
     * @var array<string, class-string<OperationHandler>>
     */
    private const HANDLERS = [
        'place.create' => PlaceCreate::class,
        'place.update' => PlaceUpdate::class,
        'place.delete' => PlaceDelete::class,
        'product.create' => ProductCreate::class,
        'product.update' => ProductUpdate::class,
        'item.add' => ItemAdd::class,
        'item.consume' => ItemConsume::class,
        'item.discard' => ItemDiscard::class,
        'item.remove' => ItemRemove::class,
        'item.open' => ItemOpen::class,
        'item.move' => ItemMove::class,
        'item.split' => ItemSplit::class,
        'item.update' => ItemUpdate::class,
    ];

    /**
     * Types that move packages: when rejected, they affected 0 packages (null for the others).
     */
    private const MOVEMENTS = ['item.add', 'item.consume', 'item.discard', 'item.remove', 'item.open', 'item.move', 'item.split'];

    public function __construct(
        private readonly ContractValidator $validator,
        private readonly Container $container,
    ) {}

    /**
     * @param  stdClass  $operation  The operation as sent (decoded JSON), with a valid envelope.
     * @return array{operation_id: string, status: string, reason?: string}
     */
    public function apply(Household $household, User $user, stdClass $operation, CarbonImmutable $now): array
    {
        // The result echoes the id as sent; everything else uses lowercase ids, which every
        // engine compares the same way.
        $sentId = $operation->id;
        $operation = self::lowercaseIds($operation);
        $id = $operation->id;

        // 1. Duplicate in this household; an id of another household is never recorded.
        $owner = DB::table('operations')->where('id', $id)->value('household_id');

        if ($owner !== null) {
            return ($owner === $household->getKey() ? Outcome::duplicate() : Outcome::rejected('id_conflict'))->result($sentId);
        }

        // Every change of one operation is undone together: a primary key taken meanwhile by
        // another household (the id check and the insert are not atomic across households)
        // becomes id_conflict and the next operation goes on.
        try {
            $outcome = DB::transaction(function () use ($household, $user, $operation, $now): Outcome {
                $outcome = $this->outcome($household, $operation, $now);
                $this->record($household, $user, $operation, $outcome, $now);

                return $outcome;
            });
        } catch (UniqueConstraintViolationException) {
            $outcome = Outcome::rejected('id_conflict');

            try {
                DB::transaction(fn () => $this->record($household, $user, $operation, $outcome, $now));
            } catch (UniqueConstraintViolationException) {
                // The operation id itself was taken by another household: not recorded.
            }
        } catch (QueryException $e) {
            // A value the contract allows but a column cannot hold (an integer beyond the
            // column, a NUL byte in text on PostgreSQL): only this operation is rejected, so
            // the batch is not refused and resent forever. Lock and deadlock errors are not
            // data errors and still abort the whole sync.
            if (! self::isDataError($e)) {
                throw $e;
            }

            $outcome = Outcome::rejected('invalid_data');

            // Only identifiers and the error class: the message, the SQL and the bindings hold
            // what people typed.
            Log::warning('Sync operation rejected: the database could not store its data', [
                'operation_type' => $operation->type,
                'operation_id' => $id,
                'household_id' => $household->getKey(),
                'sqlstate' => $e->errorInfo[0] ?? $e->getCode(),
            ]);

            try {
                DB::transaction(fn () => $this->record($household, $user, $operation, $outcome, $now));
            } catch (QueryException $e) {
                if (! self::isDataError($e) && ! $e instanceof UniqueConstraintViolationException) {
                    throw $e;
                }
                // The data as sent cannot be stored, or the operation id was taken by another
                // household meanwhile: not recorded.
            }
        }

        return $outcome->result($sentId);
    }

    /**
     * Whether a database error comes from the data (SQLSTATE class 22, "data exception"),
     * such as a numeric value out of range or a character the column cannot store.
     */
    public static function isDataError(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? $e->getCode();

        return is_string($sqlState) && str_starts_with($sqlState, '22');
    }

    /**
     * The operation with its id and the ids in its data in lowercase.
     */
    private static function lowercaseIds(stdClass $operation): stdClass
    {
        $operation = clone $operation;
        $operation->id = strtolower($operation->id);

        if (isset($operation->data) && $operation->data instanceof stdClass) {
            $operation->data = clone $operation->data;

            foreach (get_object_vars($operation->data) as $key => $value) {
                if (str_ends_with($key, '_id') && is_string($value) && Str::isUuid($value)) {
                    $operation->data->{$key} = strtolower($value);
                }
            }
        }

        return $operation;
    }

    /**
     * Operation types with a rule.
     *
     * @return list<string>
     */
    public static function types(): array
    {
        return array_keys(self::HANDLERS);
    }

    private function outcome(Household $household, stdClass $operation, CarbonImmutable $now): Outcome
    {
        // 2. Type and data. Every type of the contract has a rule.
        if (! $this->validator->knowsOperationType($operation->type)) {
            return Outcome::rejected('unsupported_operation');
        }

        if (! $this->validator->validateOperation($operation)->valid) {
            return Outcome::rejected('invalid_data');
        }

        $data = json_decode(json_encode($operation->data, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        // An integer beyond 64 bits is decoded as a float: no column can hold it.
        foreach ($data as $key => $value) {
            if (is_float($value)) {
                if (! ($value >= PHP_INT_MIN && $value < PHP_INT_MAX)) {
                    return Outcome::rejected('invalid_data');
                }

                $data[$key] = (int) $value;
            }
        }

        // 3. Aliases. product.create keeps its own id: an alias id there is an id_conflict.
        if ($operation->type !== 'product.create' && isset($data['product_id'])) {
            $data['product_id'] = ProductAlias::where('household_id', $household->getKey())
                ->where('old_product_id', $data['product_id'])
                ->value('product_id') ?? $data['product_id'];
        }

        // 4. The rule of the type.
        return $this->container->make(self::HANDLERS[$operation->type])->apply($household, $data, $now);
    }

    /**
     * 5. Records the operation with the data as sent.
     */
    private function record(Household $household, User $user, stdClass $operation, Outcome $outcome, CarbonImmutable $now): void
    {
        $appliedCount = $outcome->status === Outcome::REJECTED
            ? (in_array($operation->type, self::MOVEMENTS, true) ? 0 : null)
            : $outcome->appliedCount;

        Operation::create([
            'id' => $operation->id,
            'household_id' => $household->getKey(),
            'user_id' => $user->getKey(),
            'type' => $operation->type,
            'data' => property_exists($operation, 'data') ? $operation->data : null,
            'occurred_at' => Carbon::parse($operation->occurred_at)->utc(),
            'received_at' => $now,
            'status' => $outcome->status,
            'reason' => $outcome->reason,
            'applied_count' => $appliedCount,
        ]);
    }
}
