<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Sync\Outcome;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Item;
use Carbon\CarbonImmutable;

/**
 * item.update: writes the fields present (the last one received wins, field by field); never
 * changes count, place or product. Check order: item_closed, not_opened, opened_on_required;
 * a rejection applies no field.
 *
 * The expiry (expiry_date with expiry_month_only) is one field, normalized as in item.add.
 * No field present is applied with no effect.
 */
class ItemUpdate implements OperationHandler
{
    public function __construct(private readonly Sequence $sequence) {}

    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome
    {
        $item = Item::whereBelongsTo($household)->find($data['item_id']);

        if ($item === null) {
            return Outcome::rejected('unknown_item');
        }

        if ($item->closed_at !== null) {
            return Outcome::rejected('item_closed');
        }

        $opening = array_key_exists('opened_on', $data) || array_key_exists('opened_shelf_life_days', $data);

        if ($opening && $item->opened_on === null) {
            return Outcome::rejected('not_opened');
        }

        if (array_key_exists('opened_on', $data) && $data['opened_on'] === null) {
            return Outcome::rejected('opened_on_required');
        }

        $fields = array_intersect_key($data, array_flip(['opened_on', 'opened_shelf_life_days']));

        // The schema sends expiry_date and expiry_month_only together.
        if (array_key_exists('expiry_date', $data)) {
            [$fields['expiry_date'], $fields['expiry_month_only']] = ItemAdd::expiry($data['expiry_date'], $data['expiry_month_only']);
        }

        if ($fields !== []) {
            $item->forceFill($fields + ['seq' => $this->sequence->next($household)])->save();
        }

        return Outcome::applied();
    }
}
