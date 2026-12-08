<?php

namespace App\Domain\OpenFoodFacts;

use App\Models\OffProduct;
use App\Models\OffProductChange;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The single place where an Open Food Facts document is written to the shared cache. Only the
 * fields of the client are stored (no data about the contributors), the corrections
 * stay, the ratification drops when a correctable field changes, and each changed field leaves a
 * row in the history.
 */
class OffCacheUpdate
{
    /**
     * A document is applied only when newer than the data (by `last_modified_t`); a reload is an
     * explicit refresh and is always applied. The model is brought up to date. A row deleted
     * meanwhile is left deleted (Unchanged).
     *
     * @param  array<string, mixed>  $document  Raw Open Food Facts product.
     * @param  string  $source  `delta` or `reload`; a row that was not found is recorded as `found`.
     */
    public function apply(OffProduct $cached, array $document, string $source): OffCacheResult
    {
        $data = Client::project($document);
        $modified = isset($data['last_modified_t']) && is_numeric($data['last_modified_t']) ? (int) $data['last_modified_t'] : null;

        $result = DB::transaction(function () use ($cached, $data, $modified, $source): ?OffCacheResult {
            $row = OffProduct::whereKey($cached->getKey())->lockForUpdate()->first();
            if ($row === null) {
                return null;
            }

            $wasFound = (bool) $row->found;

            if ($wasFound && $source !== 'reload') {
                $current = $row->data['last_modified_t'] ?? null;

                if (is_numeric($current) && ($modified === null || $modified <= (int) $current)) {
                    return OffCacheResult::Older;
                }
            }

            $before = $row->replicate();
            $before->found = $wasFound;
            $before->data = $row->data;

            $row->data = $data;
            $row->found = true;
            $row->fetched_at = Date::now();

            $diffs = [];

            foreach (OffCorrections::FIELDS as $field) {
                $old = OffCorrections::offValue($before, $field);
                $new = OffCorrections::offValue($row, $field);

                if ($old !== $new) {
                    $diffs[$field] = [$old, $new];
                }
            }

            // A changed Open Food Facts value invalidates the ratification of the row.
            if ($diffs !== []) {
                $row->reviewed_at = null;
                $row->reviewed_by = null;
            }

            $row->save();

            $recordedAt = Date::now();
            $changes = count($diffs);

            foreach ($diffs as $field => [$old, $new]) {
                OffProductChange::create([
                    'barcode' => $row->barcode,
                    'field' => $field,
                    'old_value' => $old,
                    'new_value' => $new,
                    'source' => $wasFound ? $source : 'found',
                    'off_modified_at' => $modified === null ? null : Date::createFromTimestampUTC($modified),
                    'recorded_at' => $recordedAt,
                ]);
            }

            return match (true) {
                ! $wasFound => OffCacheResult::Found,
                $changes > 0 => OffCacheResult::Updated,
                default => OffCacheResult::Unchanged,
            };
        });

        if ($result === null) {
            return OffCacheResult::Unchanged;
        }

        $cached->refresh();

        return $result;
    }
}
