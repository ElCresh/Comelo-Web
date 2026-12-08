<?php

namespace App\Domain\Pantry;

/**
 * The notice shown for an operation that was not fully applied: "reduced" is a warning (the
 * rest was done), "rejected" an error, with the reason of the contract in words.
 */
final readonly class OperationNotice
{
    public function __construct(
        public string $type,
        public string $message,
    ) {}

    /**
     * @param  array{status: string, reason?: string}|null  $problem  WebResult::firstProblem()
     * @param  string|null  $pieces  Plural name of the pieces ("jars") when the items count pieces.
     * @param  string|null  $operation  Type of the operation that was rejected, when the reason depends on it.
     */
    public static function from(?array $problem, ?string $pieces = null, ?string $operation = null): ?self
    {
        if ($problem === null || $problem['status'] === 'applied' || $problem['status'] === 'duplicate') {
            return null;
        }

        return new self(
            $problem['status'] === 'reduced' ? 'warning' : 'error',
            self::message($problem['reason'] ?? null, $pieces, $operation),
        );
    }

    public static function message(?string $reason, ?string $pieces = null, ?string $operation = null): string
    {
        return match ($reason) {
            'insufficient_count' => $pieces === null
                ? __('Fewer packages were left than that: the others had already been taken.')
                : __('Fewer :pieces were left than that: the rest had already been taken.', ['pieces' => $pieces]),
            'unknown_item', 'item_closed' => __('This product is no longer in the pantry.'),
            'unknown_product' => __('This product no longer exists.'),
            'unknown_place' => __('That place no longer exists.'),
            'place_deleted' => __('That place has been deleted.'),
            'place_not_empty' => __('This place still has products: move or use them first.'),
            // The id of a new place is the only id the person can collide with.
            'id_conflict' => $operation === 'item.split' ? __('The change was not saved. Try again.') : __('That place already exists.'),
            'same_place' => __('It is already in that place.'),
            'target_mismatch' => __('That place changed in the meantime. Try again.'),
            'already_opened' => $pieces === null ? __('This package is already open.') : __('This product is already open.'),
            'not_opened' => $pieces === null ? __('This package is not open.') : __('This product is not open.'),
            'already_split' => __('This was already split.'),
            'opened_on_required' => __('The opening date is needed.'),
            'invalid_barcode' => __('This barcode is not valid.'),
            'barcode_in_use' => __('Another product already has this barcode.'),
            'invalid_data' => __('A product needs a name or a barcode.'),
            default => __('The change was not saved. Try again.'),
        };
    }

    /**
     * @return array{type: string, message: string}
     */
    public function toArray(): array
    {
        return ['type' => $this->type, 'message' => $this->message];
    }
}
