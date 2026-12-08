<?php

namespace App\Domain\OpenFoodFacts;

use App\Domain\PackagingShape;
use App\Models\OffProduct;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Administrator corrections kept beside the Open Food Facts data, which is never rewritten.
 * Each correction in `overrides` remembers the Open Food Facts value it was made against, so a
 * later change on their side can be noticed. A correction to null means "this field stays empty".
 */
class OffCorrections
{
    /**
     * @var list<string>
     */
    public const FIELDS = ['product_name_it', 'product_name_en', 'product_name_es', 'product_name', 'brands', 'quantity', 'shape'];

    /**
     * Maximum length of each correctable text, as in the product columns they fill.
     */
    public const LENGTHS = [
        'product_name_it' => 150,
        'product_name_en' => 150,
        'product_name_es' => 150,
        'product_name' => 150,
        'brands' => 100,
        'quantity' => 50,
    ];

    /**
     * The Open Food Facts fields with the corrections on top. The `shape` key is there only
     * when the shape was corrected; otherwise it is derived from the packagings and categories.
     *
     * @return array<string, mixed>
     */
    public static function effectiveData(OffProduct $product): array
    {
        if (! $product->found) {
            return [];
        }

        $data = $product->data ?? [];

        foreach ($product->overrides ?? [] as $field => $entry) {
            $data[$field] = $entry['value'] ?? null;
        }

        return $data;
    }

    /**
     * The value Open Food Facts has for a correctable field (the derived one for `shape`).
     */
    public static function offValue(OffProduct $product, string $field): ?string
    {
        self::assertField($field);

        $data = $product->found ? ($product->data ?? []) : [];

        if ($field === 'shape') {
            return self::derivedShape($data);
        }

        return is_string($data[$field] ?? null) ? $data[$field] : null;
    }

    /**
     * The shape the packagings and categories of Open Food Facts point to.
     *
     * @param  array<string, mixed>  $data
     */
    public static function derivedShape(array $data): ?string
    {
        $shapes = [];
        foreach ($data['packagings'] ?? [] as $packaging) {
            if (is_array($packaging) && is_string($packaging['shape'] ?? null)) {
                $shapes[] = $packaging['shape'];
            }
        }

        $categories = array_values(array_filter($data['categories_tags'] ?? [], is_string(...)));

        return PackagingShape::fromOpenFoodFacts($shapes, $categories);
    }

    /**
     * Sets the effective value of a field; null keeps it empty. Takes away the ratification.
     * The households whose products still hold the Open Food Facts value receive the new one.
     *
     * @throws InvalidArgumentException for an unknown field, a value too long or a shape that does not exist,
     *                                  or a product Open Food Facts does not know.
     */
    public function correct(OffProduct $product, string $field, ?string $value, User $by): void
    {
        self::assertField($field);

        if ($value !== null) {
            $value = trim($value);
            if ($value === '') {
                throw new InvalidArgumentException('A correction is a text or null.');
            }
            if ($field === 'shape' ? ! in_array($value, PackagingShape::SHAPES, true) : mb_strlen($value) > self::LENGTHS[$field]) {
                throw new InvalidArgumentException("Value not allowed for {$field}.");
            }
        }

        $this->locked($product, function (OffProduct $row) use ($field, $value, $by): void {
            if (! $row->found) {
                throw new InvalidArgumentException('A product Open Food Facts does not know cannot be corrected.');
            }

            $overrides = $row->overrides ?? [];
            $overrides[$field] = [
                'value' => $value,
                'off_value' => self::offValue($row, $field),
                'by' => $by->getKey(),
                'at' => Date::now()->toIso8601String(),
            ];

            $row->overrides = $overrides;
            $row->reviewed_at = null;
            $row->reviewed_by = null;
        });

        PropagateOffProducts::dispatchForBarcodes([$product->barcode]);
    }

    /**
     * Gives back the value of Open Food Facts: for one field, or for all of them when null.
     * The households whose products still hold the Open Food Facts value receive it.
     */
    public function realign(OffProduct $product, ?string $field = null): void
    {
        if ($field !== null) {
            self::assertField($field);
        }

        $this->locked($product, function (OffProduct $row) use ($field): void {
            $overrides = $field === null ? [] : array_diff_key($row->overrides ?? [], [$field => true]);

            $row->overrides = $overrides === [] ? null : $overrides;
        });

        PropagateOffProducts::dispatchForBarcodes([$product->barcode]);
    }

    /**
     * Marks the product as checked as it is now.
     */
    public function ratify(OffProduct $product, User $by): void
    {
        $this->locked($product, function (OffProduct $row) use ($by): void {
            $row->reviewed_at = Date::now();
            $row->reviewed_by = $by->getKey();
        });
    }

    /**
     * The corrected fields whose Open Food Facts value is no longer the one they were made against.
     *
     * @return list<string>
     */
    public function offChangedFields(OffProduct $product): array
    {
        $changed = [];
        foreach ($product->overrides ?? [] as $field => $entry) {
            if (in_array($field, self::FIELDS, true) && ($entry['off_value'] ?? null) !== self::offValue($product, $field)) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    /**
     * Search results with the corrections on top: only the fields whose keys were corrected are
     * replaced (the name when any of the name keys was), the rest keeps what the search found.
     * One query for all the results; meant for the cached answers, so a correction shows at once.
     *
     * @param  list<array{barcode: string, name: string, brand: ?string, quantity: ?string, shape: ?string}>  $results
     * @return list<array{barcode: string, name: string, brand: ?string, quantity: ?string, shape: ?string}>
     */
    public static function overlaySearch(array $results, string $locale): array
    {
        if ($results === []) {
            return $results;
        }

        $rows = OffProduct::whereIn('barcode', array_column($results, 'barcode'))
            ->whereNotNull('overrides')
            ->get()
            ->keyBy('barcode');

        if ($rows->isEmpty()) {
            return $results;
        }

        foreach ($results as $index => $result) {
            $row = $rows->get($result['barcode']);

            if ($row === null || ! $row->found) {
                continue;
            }

            $corrected = array_keys($row->overrides ?? []);
            $fields = Lookup::fields($row, $locale);

            if (array_filter($corrected, fn (string $field): bool => str_starts_with($field, 'product_name')) !== [] && $fields['name'] !== null) {
                $results[$index]['name'] = $fields['name'];
            }
            foreach (['brands' => 'brand', 'quantity' => 'quantity', 'shape' => 'shape'] as $key => $field) {
                if (in_array($key, $corrected, true)) {
                    $results[$index][$field] = $fields[$field];
                }
            }
        }

        return $results;
    }

    private static function assertField(string $field): void
    {
        if (! in_array($field, self::FIELDS, true)) {
            throw new InvalidArgumentException("{$field} cannot be corrected.");
        }
    }

    /**
     * Changes the row under a lock, so two administrators never overwrite each other, and
     * brings the given model up to date.
     *
     * @param  callable(OffProduct): void  $change
     */
    private function locked(OffProduct $product, callable $change): void
    {
        DB::transaction(function () use ($product, $change): void {
            $row = OffProduct::whereKey($product->getKey())->lockForUpdate()->firstOrFail();
            $change($row);
            $row->save();
        });

        $product->refresh();
    }
}
