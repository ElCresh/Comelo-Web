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

    /** Child tables in deletion order: references go before the rows they point to. */
    private const CHILD_TABLES = [
        'items',
        'product_aliases',
        'products',
        'places',
        'operations',
        'household_invitations',
        'household_members',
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
                        DB::transaction(function () use ($household) {
                            foreach (self::CHILD_TABLES as $table) {
                                DB::table($table)->where('household_id', $household->id)->delete();
                            }

                            $household->forceDelete();
                        });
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
}
