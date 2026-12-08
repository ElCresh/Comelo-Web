<?php

namespace App\Domain\Sync;

use App\Domain\OpenFoodFacts\CompleteProducts;
use App\Exceptions\CodedValidationException;
use App\Models\Household;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Applies the operations of a sync request and collects the changes after the cursor.
 *
 * The envelope of the request (cursor, at most 500 operations, id, type and occurred_at of
 * each) is validated against SyncRequest before this runs; type and data of each operation
 * are checked one by one.
 */
class SyncHousehold
{
    public function __construct(
        private readonly OperationApplier $applier,
        private readonly ChangeSet $changes,
    ) {}

    /**
     * @param  list<stdClass>  $operations  Operations as sent (decoded JSON), in order.
     * @return array{results: list<array<string, string>>, changes: array<string, mixed>, cursor: int}
     *
     * @throws CodedValidationException invalid_cursor when the cursor is ahead of the household.
     */
    public function __invoke(Household $household, User $user, int $cursor, array $operations): array
    {
        $response = DB::transaction(function () use ($household, $user, $cursor, $operations): array {
            // Syncs of the same household are applied one at a time.
            $locked = Household::whereKey($household->getKey())->lockForUpdate()->firstOrFail();

            if ($cursor > $locked->last_seq) {
                throw CodedValidationException::withCode('invalid_cursor', ['cursor' => __('comelo.errors.invalid_cursor')]);
            }

            $now = Date::now()->toImmutable();
            $results = [];

            foreach ($operations as $operation) {
                $results[] = $this->applier->apply($locked, $user, $operation, $now);
            }

            // A rolled back operation may have left an unused value on the model: read it again.
            $last = (int) DB::table('households')->where('id', $locked->getKey())->value('last_seq');

            return [
                'results' => $results,
                'changes' => $this->changes->since($locked, $cursor),
                'cursor' => $last,
            ];
        });

        $this->afterCommit($household);

        return $response;
    }

    /**
     * Runs once the sync is committed: starts the completion of the products that have a
     * barcode and were not completed yet. With the sync queue driver the job runs after the
     * response, so the request never waits for Open Food Facts.
     */
    protected function afterCommit(Household $household): void
    {
        $pending = Product::where('household_id', $household->getKey())
            ->whereNotNull('barcode')
            ->whereNull('off_completed_at')
            ->exists();

        if (! $pending) {
            return;
        }

        if (config('queue.default') === 'sync') {
            CompleteProducts::dispatchAfterResponse($household->getKey(), 1, App::getLocale());
        } else {
            CompleteProducts::dispatch($household->getKey(), 1, App::getLocale())->afterCommit();
        }
    }
}
