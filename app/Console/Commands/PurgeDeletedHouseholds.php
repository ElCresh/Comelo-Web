<?php

namespace App\Console\Commands;

use App\Models\Household;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PurgeDeletedHouseholds extends Command
{
    protected $signature = 'comelo:purge-deleted-households';

    protected $description = 'Permanently remove households deleted more than 30 days ago, with all their data';

    public const RETENTION_DAYS = 30;

    /** Rows deleted per statement, each batch in its own transaction. */
    public const BATCH_SIZE = 1000;

    public static int $batchSize = self::BATCH_SIZE;

    /**
     * Child tables in deletion order (references go before the rows they point to), each with the
     * column that, together with household_id, identifies a row: the primary key, or the other half
     * of a composite one.
     */
    private const CHILD_TABLES = [
        'items' => 'id',
        'product_aliases' => 'old_product_id',
        'products' => 'id',
        'places' => 'id',
        'operations' => 'id',
        'household_invitations' => 'id',
        'household_members' => 'user_id',
    ];

    public function handle(): int
    {
        $purged = 0;
        $failed = 0;

        Household::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays(self::RETENTION_DAYS))
            ->chunkById(100, function ($households) use (&$purged, &$failed) {
                foreach ($households as $household) {
                    // One household that cannot be removed must not keep the others forever.
                    try {
                        $this->purge($household);
                        $purged++;
                    } catch (Throwable $e) {
                        $failed++;
                        Log::error('Could not purge a deleted household.', ['household_id' => $household->id, 'exception' => $e]);
                        $this->error("Could not purge household {$household->id}: {$e->getMessage()}");
                    }
                }
            });

        if ($failed > 0) {
            $this->error("Purged {$purged} deleted household(s), {$failed} failed.");

            return self::FAILURE;
        }

        $this->info("Purged {$purged} deleted household(s).");

        return self::SUCCESS;
    }

    /**
     * Deletes the household's rows in short transactions, so a large household does not hold locks
     * for long. The household is already soft-deleted, so the app never sees the partial state, and
     * a purge cut short is finished by the next run.
     */
    private function purge(Household $household): void
    {
        foreach (self::CHILD_TABLES as $table => $key) {
            do {
                $keys = DB::table($table)
                    ->where('household_id', $household->id)
                    ->limit(static::$batchSize)
                    ->pluck($key)
                    ->all();

                if ($keys !== []) {
                    DB::transaction(fn () => DB::table($table)
                        ->where('household_id', $household->id)
                        ->whereIn($key, $keys)
                        ->delete());
                }
            } while (count($keys) === static::$batchSize);
        }

        DB::transaction(fn () => $household->forceDelete());
    }
}
