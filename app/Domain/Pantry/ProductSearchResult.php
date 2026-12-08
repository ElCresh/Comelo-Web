<?php

namespace App\Domain\Pantry;

/**
 * What the add-product search found, in the order it is shown: the household's catalogue (with
 * the place proposed for a new package), the Open Food Facts product of a typed barcode, then
 * the Open Food Facts products whose name matches.
 *
 * $typedBarcode is the text as a normalized product barcode, when it is one. $barcodeProblem
 * says why there is no product for a typed code: not_found, restricted, limited (too many
 * lookups by this person) or unavailable. $offUnavailable means Open Food Facts could not be
 * searched by name (limit reached or no answer). $external is true when Open Food Facts was
 * part of the search (an explicit request), false for the catalogue alone.
 */
final readonly class ProductSearchResult
{
    /**
     * @param  list<array{product_id: string, name: string, brand: ?string, quantity: ?string, shape: string, units_per_package: ?int, barcode: ?string, place_id: ?string}>  $catalog
     * @param  array{barcode: string, name: ?string, brand: ?string, quantity: ?string, shape: ?string}|null  $barcode
     * @param  list<array{barcode: string, name: string, brand: ?string, quantity: ?string, shape: ?string}>  $off
     */
    public function __construct(
        public array $catalog = [],
        public ?string $typedBarcode = null,
        public ?array $barcode = null,
        public ?string $barcodeProblem = null,
        public array $off = [],
        public bool $offUnavailable = false,
        public bool $external = false,
    ) {}
}
