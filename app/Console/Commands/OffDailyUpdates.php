<?php

namespace App\Console\Commands;

use App\Domain\Barcode;
use App\Domain\OpenFoodFacts\CompleteProducts;
use App\Domain\OpenFoodFacts\DeltaFiles;
use App\Domain\OpenFoodFacts\OffCacheResult;
use App\Domain\OpenFoodFacts\OffCacheUpdate;
use App\Domain\OpenFoodFacts\PropagateOffProducts;
use App\Models\Household;
use App\Models\OffDeltaImport;
use App\Models\OffProduct;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class OffDailyUpdates extends Command
{
    private const BASE_URL = 'https://static.openfoodfacts.org/data/delta/';

    protected $signature = 'comelo:off-daily-updates';

    protected $description = 'Update the cached Open Food Facts products from the daily delta files';

    /**
     * Imports the delta files not read yet, oldest first. A file is recorded only after it was
     * read completely, and the updates of the households are queued after that; a file that
     * fails is left for the next attempt and stops the run, so no file is skipped.
     */
    public function handle(OffCacheUpdate $update): int
    {
        if (! config('comelo.off_daily_updates') || ! OffProduct::query()->exists()) {
            return self::SUCCESS;
        }

        $now = Date::now()->utc();
        $dayStart = CarbonImmutable::instance($now)->startOfDay();

        if (OffDeltaImport::where('ends_at', '>', $dayStart)->exists()) {
            return self::SUCCESS;
        }

        $status = $this->importMissing($update);

        // Last attempt of the day: the file of the day did not arrive.
        if ($now->hour === 12 && ! OffDeltaImport::where('ends_at', '>', $dayStart)->exists()) {
            Log::warning('Open Food Facts: the file of the day is not available at '.$now->format('H:i').' UTC; the next run will import every missing file.');
        }

        return $status;
    }

    private function importMissing(OffCacheUpdate $update): int
    {
        try {
            $files = $this->missingFiles();
        } catch (Throwable $e) {
            Log::error('Open Food Facts: cannot read the index of the delta files: '.$e->getMessage());
            $this->error('Cannot read the index of the delta files.');

            return self::FAILURE;
        }

        $last = OffDeltaImport::max('ends_at');
        if ($files !== [] && $last !== null && $files[0]['starts_at']->gt(CarbonImmutable::parse($last, 'UTC'))) {
            Log::warning(sprintf(
                'Open Food Facts: gap in the delta files, nothing between %s and %s UTC; the products changed in that period stay as they are until reloaded.',
                CarbonImmutable::parse($last, 'UTC')->format('Y-m-d H:i'),
                $files[0]['starts_at']->format('Y-m-d H:i'),
            ));
        }

        foreach ($files as $file) {
            try {
                $this->importFile($file['name'], $file['starts_at'], $file['ends_at'], $update);
            } catch (Throwable $e) {
                Log::error("Open Food Facts: cannot import {$file['name']}: ".$e->getMessage());
                $this->error("Cannot import {$file['name']}.");

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /**
     * The files of the index not imported yet, oldest first. On the first run only those that
     * end after the oldest data of the cache.
     *
     * @return list<array{name: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>
     */
    private function missingFiles(): array
    {
        $response = Http::withUserAgent((string) config('comelo.off_user_agent'))
            ->timeout(60)
            ->get(self::BASE_URL.'index.txt');

        if ($response->failed()) {
            throw new RuntimeException('The index answered '.$response->status().'.');
        }

        $imported = OffDeltaImport::pluck('file')->flip();
        // Nothing older than the cache is read: on the first run the oldest data of the cache is
        // the limit, afterwards the start of the first file imported.
        $limit = $imported->isEmpty() ? OffProduct::min('fetched_at') : OffDeltaImport::min('starts_at');
        $since = $limit === null ? null : CarbonImmutable::parse($limit, 'UTC');

        $files = [];
        foreach (preg_split('/\R/', $response->body()) ?: [] as $line) {
            $name = trim($line);
            $range = DeltaFiles::parseName($name);

            if ($range === null || $imported->has($name) || ($since !== null && $range['ends_at']->lte($since))) {
                continue;
            }

            $files[] = ['name' => $name, ...$range];
        }

        usort($files, fn (array $a, array $b) => $a['starts_at'] <=> $b['starts_at']);

        return $files;
    }

    private function importFile(string $name, CarbonImmutable $startsAt, CarbonImmutable $endsAt, OffCacheUpdate $update): void
    {
        $directory = storage_path('app/off-delta');
        File::ensureDirectoryExists($directory);
        $path = $directory.DIRECTORY_SEPARATOR.$name;

        try {
            $response = Http::withUserAgent((string) config('comelo.off_user_agent'))
                ->timeout(600)
                ->sink($path)
                ->get(self::BASE_URL.$name);

            if ($response->failed()) {
                throw new RuntimeException('The download answered '.$response->status().'.');
            }

            [$read, $updated, $found] = $this->readFile($path, $update);
        } finally {
            File::delete($path);
        }

        OffDeltaImport::create([
            'file' => $name,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'imported_at' => Date::now(),
            'products_read' => $read,
            'products_updated' => count($updated),
            'products_found' => count($found),
            'households_queued' => 0,
        ]);

        $queued = $this->queueHouseholds($updated, $found);
        OffDeltaImport::whereKey($name)->update(['households_queued' => $queued]);

        $this->info("{$name}: read {$read}, updated ".count($updated).', found '.count($found).", households queued {$queued}.");
    }

    /**
     * @return array{int, list<string>, list<string>} Lines read, codes updated, codes found.
     */
    private function readFile(string $path, OffCacheUpdate $update): array
    {
        // Once per file: the keys are the normalized codes of the cache, found or not.
        $cached = OffProduct::query()->toBase()->pluck('found', 'barcode');
        $read = 0;
        $updated = [];
        $found = [];

        foreach (DeltaFiles::lines($path) as $line) {
            $read++;

            if (preg_match('/"code"\s*:\s*"(\d+)"/', $line, $match) !== 1) {
                continue;
            }

            $barcode = Barcode::classify($match[1])['normalized'];
            if ($barcode === null || ! $cached->has($barcode)) {
                continue;
            }

            $document = json_decode($line, true);
            if (! is_array($document) || ! isset($document['code']) || ! is_string($document['code'])
                || Barcode::classify($document['code'])['normalized'] !== $barcode) {
                continue;
            }

            $row = OffProduct::find($barcode);
            if ($row === null) {
                continue;
            }

            match ($update->apply($row, $document, 'delta')) {
                OffCacheResult::Updated => $updated[$barcode] = true,
                OffCacheResult::Found => $found[$barcode] = true,
                default => null,
            };
        }

        return [$read, array_map('strval', array_keys($updated)), array_map('strval', array_keys($found))];
    }

    /**
     * Queues the propagation for the codes updated and the completion for those found.
     *
     * @param  list<string>  $updated
     * @param  list<string>  $found
     * @return int The households that got a job.
     */
    private function queueHouseholds(array $updated, array $found): int
    {
        $propagated = $updated === [] ? collect() : Product::whereIn('barcode', $updated)
            ->whereNotNull('off_completed_at')
            ->whereIn('household_id', Household::query()->select('id'))
            ->distinct()
            ->pluck('household_id');
        PropagateOffProducts::dispatchForBarcodes($updated);

        $pending = collect();
        foreach (array_chunk($found, 500) as $codes) {
            $pending = $pending->merge(
                Product::whereIn('barcode', $codes)
                    ->whereNull('off_completed_at')
                    ->whereIn('household_id', Household::query()->select('id'))
                    ->distinct()
                    ->pluck('household_id'),
            );
        }

        $pending = $pending->unique()->values();
        foreach ($pending as $householdId) {
            CompleteProducts::dispatch((string) $householdId, 1, $this->ownerLocale((string) $householdId));
        }

        return $propagated->merge($pending)->unique()->count();
    }

    private function ownerLocale(string $householdId): ?string
    {
        $locale = DB::table('household_members')
            ->join('users', 'users.id', '=', 'household_members.user_id')
            ->where('household_members.household_id', $householdId)
            ->where('household_members.role', 'owner')
            ->value('users.locale');

        return is_string($locale) && $locale !== '' ? $locale : null;
    }
}
