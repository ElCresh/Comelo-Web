<?php

namespace App\Domain\Pantry;

use App\Models\Item;
use App\Models\Product;
use App\Support\Urgency;
use Normalizer;

/**
 * One line of the pantry: identical items shown together with the sum of their packages, or a
 * single opened item. A line counts packages or counts pieces (counts_pieces), never both.
 * The sheet shows the quantity in full ("8 jars of 125 g"), the list only the count of pieces ("8 jars").
 * Actions on the line take from the oldest item first.
 */
final readonly class PantryRow
{
    /**
     * @param  list<Item>  $items  oldest first (created_at, then id)
     * @param  list<string>  $itemIds  ids of $items, in the same order
     */
    public function __construct(
        public string $key,
        public array $items,
        public array $itemIds,
        public Product $product,
        public string $placeId,
        public string $name,
        public ?string $brand,
        public string $shape,
        public int $count,
        public bool $countsPieces,
        public ?string $quantity,
        public ?string $listQuantity,
        public ?string $expiryDate,
        public bool $monthOnly,
        public ?string $openedOn,
        public bool $opened,
        public ?string $expiry,
        public Urgency $urgency,
        public ?string $expiryLabel,
        public string $searchName,
    ) {}

    /**
     * The item an action on the line starts from.
     */
    public function oldest(): Item
    {
        return $this->items[0];
    }

    /**
     * Whether the line belongs in the "use soon" showcase.
     */
    public function inShowcase(): bool
    {
        return in_array($this->urgency, [Urgency::Expired, Urgency::Today, Urgency::Tomorrow, Urgency::Soon], true);
    }

    /**
     * Text the client-side search compares with: lower case, without accents.
     */
    public static function searchKey(string $text): string
    {
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
        $text = preg_replace('/\p{Mn}+/u', '', $decomposed === false ? $text : $decomposed) ?? $text;

        return mb_strtolower(trim($text));
    }
}
