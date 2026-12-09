<?php

namespace App\Domain\Admin;

use App\Models\OffContribution;
use App\Models\OffProduct;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The barcodes that households have in their pantry and Open Food Facts does not know.
 *
 * Nothing here identifies a household or a person: only the code, how many households have it,
 * the values they typed, and the decision of the administrators.
 */
class UnknownBarcodes
{
    public const PENDING = 'pending';

    /** The codes already sent to Open Food Facts, or that it knew when the sending started. */
    public const SENT_FILTER = 'sent_history';

    private const SENT_STATUSES = [OffContribution::SENT, OffContribution::ALREADY_ON_OFF];

    private const FIELDS = ['name', 'brand', 'package_description', 'shape'];

    /**
     * One row per barcode: barcode, household_count, status (null while nobody decided).
     * The status is a decision of OffContribution or self::PENDING. With self::SENT_FILTER the
     * rows are the codes sent or found on Open Food Facts, whatever the cache says now; their
     * household count may be 0.
     *
     * @return Builder<OffProduct>
     */
    public static function query(?string $status): Builder
    {
        if ($status === self::SENT_FILTER) {
            return self::sentQuery();
        }

        $query = OffProduct::query()
            ->join('products', 'products.barcode', '=', 'off_products.barcode')
            ->join('households', function ($join): void {
                $join->on('households.id', '=', 'products.household_id')->whereNull('households.deleted_at');
            })
            ->leftJoin('off_contributions', 'off_contributions.barcode', '=', 'off_products.barcode')
            ->where('off_products.found', false)
            ->groupBy('off_products.barcode', 'off_contributions.status')
            ->select('off_products.barcode', 'off_contributions.status')
            ->selectRaw('count(distinct products.household_id) as household_count');

        return self::filterByStatus($query, $status);
    }

    /**
     * Keeps the rows with the decision, or without any decision for self::PENDING. A null or
     * empty status keeps them all. The query must join off_contributions, so it does not apply to
     * self::SENT_FILTER, which is a query of its own.
     *
     * @param  Builder<OffProduct>  $query
     * @return Builder<OffProduct>
     */
    public static function filterByStatus(Builder $query, ?string $status): Builder
    {
        if ($status === self::PENDING) {
            $query->whereNull('off_contributions.status');
        } elseif ($status !== null && $status !== '') {
            $query->where('off_contributions.status', $status);
        }

        return $query;
    }

    /**
     * The sent codes, as rows of the same shape as query(). The subquery takes the name of the
     * cache table so that the page can search, sort and find a record as on the other rows.
     *
     * @return Builder<OffProduct>
     */
    private static function sentQuery(): Builder
    {
        $sent = DB::table('off_contributions')
            ->leftJoin('products', 'products.barcode', '=', 'off_contributions.barcode')
            ->leftJoin('households', function ($join): void {
                $join->on('households.id', '=', 'products.household_id')->whereNull('households.deleted_at');
            })
            ->whereIn('off_contributions.status', self::SENT_STATUSES)
            ->groupBy('off_contributions.barcode', 'off_contributions.status')
            ->select('off_contributions.barcode', 'off_contributions.status')
            ->selectRaw('count(distinct households.id) as household_count');

        return OffProduct::query()->fromSub($sent, 'off_products')->select('off_products.*');
    }

    /**
     * What the households typed for the barcode, per field, most common first. Values that differ
     * only in case or in surrounding spaces count together and show the first spelling seen.
     *
     * @return array<string, list<array{value: string, count: int}>>
     */
    public static function values(string $barcode): array
    {
        $rows = DB::table('products')
            ->join('households', function ($join): void {
                $join->on('households.id', '=', 'products.household_id')->whereNull('households.deleted_at');
            })
            ->where('products.barcode', $barcode)
            ->orderBy('products.created_at')
            ->orderBy('products.id')
            ->get(array_map(fn (string $field): string => "products.{$field}", self::FIELDS));

        $result = [];

        foreach (self::FIELDS as $field) {
            $groups = [];

            foreach ($rows as $row) {
                $value = trim((string) $row->{$field});

                if ($value === '') {
                    continue;
                }

                $key = mb_strtolower($value);
                $groups[$key] ??= ['value' => $value, 'count' => 0];
                $groups[$key]['count']++;
            }

            $groups = array_values($groups);
            usort($groups, fn (array $a, array $b): int => $b['count'] <=> $a['count']);
            $result[$field] = $groups;
        }

        return $result;
    }
}
