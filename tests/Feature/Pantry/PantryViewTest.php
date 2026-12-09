<?php

namespace Tests\Feature\Pantry;

use App\Domain\Contract\Contract;
use App\Domain\Pantry\PantryData;
use App\Domain\Pantry\PantryRow;
use App\Domain\Pantry\PantryView;
use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use App\Models\User;
use App\Support\Urgency;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

class PantryViewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Household $household;

    private Place $fridge;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['showcase_threshold_days' => 7]);
        $this->household = Household::factory()->withOwner($this->user)->create(['last_seq' => 42]);
        $this->fridge = $this->place('Fridge', 0);
    }

    private function place(string $name, int $position, string $type = 'fridge'): Place
    {
        return Place::factory()->create([
            'household_id' => $this->household->id,
            'name' => $name,
            'type' => $type,
            'position' => $position,
        ]);
    }

    private function product(string $name, array $attributes = []): Product
    {
        return Product::factory()->create(['household_id' => $this->household->id, 'name' => $name] + $attributes);
    }

    private function item(Product $product, array $attributes = []): Item
    {
        return Item::factory()->create($attributes + [
            'household_id' => $this->household->id,
            'product_id' => $product->id,
            'place_id' => $this->fridge->id,
        ]);
    }

    private function pantryAt(string $now = '2026-12-06 10:00:00'): PantryData
    {
        return app(PantryView::class)($this->household, $this->user, CarbonImmutable::parse($now, 'UTC'));
    }

    /**
     * @param  list<PantryRow>  $rows
     * @return list<string>
     */
    private function names(array $rows): array
    {
        return array_map(fn (PantryRow $row) => $row->name, $rows);
    }

    public function test_showcase_holds_items_within_the_threshold(): void
    {
        $this->item($this->product('Within'), ['expiry_date' => '2026-12-13']);
        $this->item($this->product('Beyond'), ['expiry_date' => '2026-12-14']);
        $this->item($this->product('Closed'), ['expiry_date' => '2026-12-07', 'count' => 0, 'closed_at' => now()]);

        $data = $this->pantryAt();

        $this->assertSame(['Within'], $this->names($data->showcase));
        $this->assertSame(Urgency::Soon, $data->showcase[0]->urgency);
        $this->assertSame('in 7 days', $data->showcase[0]->expiryLabel);
        $this->assertSame(42, $data->cursor);

        $this->user->showcase_threshold_days = 8;
        $this->assertSame(['Within', 'Beyond'], $this->names($this->pantryAt()->showcase));
    }

    public function test_expired_items_come_first_in_the_showcase(): void
    {
        $this->item($this->product('Banana'), ['expiry_date' => '2026-12-08']);
        $this->item($this->product('apple'), ['expiry_date' => '2026-12-08']);
        $this->item($this->product('Milk'), ['expiry_date' => '2026-12-06']);
        $this->item($this->product('Yogurt'), ['expiry_date' => '2026-12-01']);
        $this->item($this->product('Bread'), ['expiry_date' => '2026-12-07']);

        $rows = $this->pantryAt()->showcase;

        $this->assertSame(['Yogurt', 'Milk', 'Bread', 'apple', 'Banana'], $this->names($rows));
        $this->assertSame(
            [Urgency::Expired, Urgency::Today, Urgency::Tomorrow, Urgency::Soon, Urgency::Soon],
            array_map(fn (PantryRow $row) => $row->urgency, $rows),
        );
    }

    public function test_month_only_dates_count_as_end_of_month(): void
    {
        $cases = json_decode(file_get_contents(Contract::path('api/fixtures/effective-expiry.json')), true);
        $this->assertNotEmpty($cases);

        foreach ($cases as $i => $case) {
            $this->item($this->product('Case '.$i), [
                'expiry_date' => $case['expiry_date'],
                'expiry_month_only' => $case['expiry_month_only'],
                'opened_on' => $case['opened_on'],
                'opened_shelf_life_days' => $case['opened_shelf_life_days'],
            ]);
        }

        $rows = collect($this->pantryAt()->places[0]['rows'])->keyBy('name');

        foreach ($cases as $i => $case) {
            $this->assertSame($case['expected'], $rows['Case '.$i]->expiry, 'case '.$i);
        }

        // A month-only date of this month counts as its last day: in the showcase, not expired.
        $this->household->items()->delete();
        $this->item($this->product('December'), ['expiry_date' => '2026-12-01', 'expiry_month_only' => true]);
        $this->user->showcase_threshold_days = 30;
        $showcase = $this->pantryAt('2026-12-20 10:00:00')->showcase;
        $this->assertSame(['December'], $this->names($showcase));
        $this->assertSame(Urgency::Soon, $showcase[0]->urgency);
    }

    public function test_items_without_date_never_enter_the_showcase_and_close_their_place(): void
    {
        $this->user->showcase_threshold_days = 30;
        $this->item($this->product('Aaa no date'));
        $this->item($this->product('Zzz dated'), ['expiry_date' => '2026-12-07']);
        $this->item($this->product('Later'), ['expiry_date' => '2027-06-01']);

        $data = $this->pantryAt();

        $this->assertSame(['Zzz dated'], $this->names($data->showcase));
        $rows = $data->places[0]['rows'];
        $this->assertSame(['Zzz dated', 'Later', 'Aaa no date'], $this->names($rows));
        $this->assertSame(Urgency::None, $rows[2]->urgency);
        $this->assertNull($rows[2]->expiry);
        $this->assertSame(Urgency::Later, $rows[1]->urgency);
        $this->assertSame('Jun 1, 2027', $rows[1]->expiryLabel);
    }

    public function test_pad_groups_rows_by_place_in_place_order(): void
    {
        $pantry = $this->place('Pantry', 2, 'pantry');
        $freezer = $this->place('Freezer', 1, 'freezer');
        $empty = $this->place('Cellar', 3, 'other');
        $milk = $this->product('Milk', ['package_description' => '1 l']);
        $peas = $this->product('Peas');

        // Identical items make one row; opened items and other expiries stay apart.
        $oldest = $this->item($milk, ['count' => 2, 'expiry_date' => '2026-12-10', 'created_at' => '2026-12-01 08:00:00']);
        $newer = $this->item($milk, ['count' => 3, 'expiry_date' => '2026-12-10', 'created_at' => '2026-12-02 08:00:00']);
        $this->item($milk, ['count' => 1, 'expiry_date' => '2026-12-10', 'opened_on' => '2026-12-05']);
        $this->item($milk, ['count' => 1, 'expiry_date' => '2026-12-10', 'expiry_month_only' => true]);
        $this->item($peas, ['place_id' => $freezer->id, 'expiry_date' => '2027-01-31']);
        $this->item($peas, ['place_id' => $pantry->id, 'expiry_date' => '2027-01-31']);

        $data = $this->pantryAt();

        $this->assertSame(
            ['Fridge', 'Freezer', 'Pantry', 'Cellar'],
            array_map(fn (array $group) => $group['place']->name, $data->places),
        );
        $this->assertSame([], $data->places[3]['rows']);
        $this->assertSame($empty->id, $data->places[3]['place']->id);

        $fridgeRows = $data->places[0]['rows'];
        $this->assertCount(3, $fridgeRows);

        $grouped = collect($fridgeRows)->firstWhere('count', 5);
        $this->assertSame(5, $grouped->count);
        $this->assertSame([$oldest->id, $newer->id], $grouped->itemIds);
        $this->assertSame($oldest->id, $grouped->key);
        $this->assertSame('5 packs of 1 l', $grouped->quantity);
        $this->assertSame('5 packs of 1 l', $grouped->listQuantity);
        $this->assertFalse($grouped->opened);

        $opened = collect($fridgeRows)->firstWhere('opened', true);
        $this->assertSame(1, $opened->count);
        $this->assertCount(1, $opened->itemIds);

        // Same date, but month only: its own line, at the end of the month.
        $this->assertSame('2026-12-31', $fridgeRows[2]->expiry);
        $this->assertTrue($fridgeRows[2]->monthOnly);
        $this->assertSame(['Peas'], $this->names($data->places[1]['rows']));
        $this->assertSame(['Peas'], $this->names($data->places[2]['rows']));

        // The showcase uses the same rows.
        $this->assertSame(5, collect($data->showcase)->firstWhere('key', $grouped->key)?->count);
    }

    public function test_other_households_are_never_read(): void
    {
        $other = Household::factory()->create();
        Item::factory()->create(['household_id' => $other->id, 'expiry_date' => '2026-12-07']);

        $data = $this->pantryAt();

        $this->assertSame([], $data->showcase);
        $this->assertCount(1, $data->places);
    }

    public function test_urgency_uses_the_user_timezone(): void
    {
        $this->user->timezone = 'Europe/Rome';
        $this->item($this->product('Sunday'), ['expiry_date' => '2026-12-06']);
        $this->item($this->product('Monday'), ['expiry_date' => '2026-12-07']);
        $this->item($this->product('Tuesday'), ['expiry_date' => '2026-12-08']);

        // 23:30 UTC on Sunday is already 00:30 on Monday in Rome.
        $rows = collect($this->pantryAt('2026-12-06 23:30:00')->showcase)->keyBy('name');

        $this->assertSame(Urgency::Expired, $rows['Sunday']->urgency);
        $this->assertSame(Urgency::Today, $rows['Monday']->urgency);
        $this->assertSame(Urgency::Tomorrow, $rows['Tuesday']->urgency);

        $this->user->timezone = 'UTC';
        $rows = collect($this->pantryAt('2026-12-06 23:30:00')->showcase)->keyBy('name');
        $this->assertSame(Urgency::Today, $rows['Sunday']->urgency);
    }

    public function test_search_name_is_lowercase_without_accents(): void
    {
        $this->item($this->product('Caffè Crème Brûlée'));

        $this->assertSame('caffe creme brulee', $this->pantryAt()->places[0]['rows'][0]->searchName);
    }

    public function test_rows_carry_the_brand_and_search_it(): void
    {
        $this->item($this->product('Arrosto di suino', ['brand' => 'Lidl']));
        $this->item($this->product('Pane', ['brand' => '']));

        $rows = collect($this->pantryAt()->places[0]['rows'])->keyBy('name');

        $this->assertSame('Lidl', $rows['Arrosto di suino']->brand);
        $this->assertSame('arrosto di suino lidl', $rows['Arrosto di suino']->searchName);
        $this->assertNull($rows['Pane']->brand);
        $this->assertSame('pane', $rows['Pane']->searchName);
    }

    public function test_items_that_differ_only_in_counts_pieces_are_two_rows(): void
    {
        $pesto = $this->product('Pesto', ['shape' => 'jar', 'package_description' => '2 x 190 g', 'units_per_package' => 2]);
        $packages = $this->item($pesto, ['count' => 1, 'expiry_date' => '2026-12-10', 'counts_pieces' => false]);
        $pieces = $this->item($pesto, ['count' => 4, 'expiry_date' => '2026-12-10', 'counts_pieces' => true]);
        $this->item($pesto, ['count' => 2, 'expiry_date' => '2026-12-10', 'counts_pieces' => true]);

        $rows = collect($this->pantryAt()->places[0]['rows']);

        $this->assertCount(2, $rows);
        $this->assertFalse($rows->firstWhere('key', $packages->id)->countsPieces);
        $pieceRow = $rows->first(fn (PantryRow $row): bool => $row->countsPieces);
        $this->assertSame(6, $pieceRow->count);
        $this->assertContains($pieces->id, $pieceRow->itemIds);
        $this->assertCount(2, $pieceRow->itemIds);
        $this->assertSame('6 jars of 190 g', $pieceRow->quantity);
        $this->assertSame('6 jars', $pieceRow->listQuantity);
    }

    public function test_a_pieces_row_names_the_piece_by_shape_and_omits_an_unknown_quantity(): void
    {
        $this->item($this->product('Water', ['shape' => 'bottle', 'package_description' => '6 x 1.5 l']), ['count' => 1, 'counts_pieces' => true, 'expiry_date' => '2026-12-10']);
        $this->item($this->product('Eggs', ['shape' => 'egg-carton', 'package_description' => null]), ['count' => 3, 'counts_pieces' => true, 'expiry_date' => '2026-12-11']);

        $rows = collect($this->pantryAt()->places[0]['rows'])->keyBy('name');

        $this->assertSame('1 bottle of 1.5 l', $rows['Water']->quantity);
        $this->assertSame('3 pieces', $rows['Eggs']->quantity);
        $this->assertSame('1 bottle', $rows['Water']->listQuantity);
        $this->assertSame('3 pieces', $rows['Eggs']->listQuantity);
    }

    public function test_several_packs_say_how_many_packs_and_what_each_holds(): void
    {
        $this->item($this->product('Yogurt', ['shape' => 'jar', 'package_description' => '2 x 125 g', 'units_per_package' => 2]), ['count' => 2, 'counts_pieces' => false, 'expiry_date' => '2026-12-10']);
        $this->item($this->product('Ravioli', ['package_description' => '250 g']), ['count' => 2, 'counts_pieces' => false, 'expiry_date' => '2026-12-11']);
        $this->item($this->product('Juice', ['package_description' => '4 x 20 cl']), ['count' => 1, 'counts_pieces' => false, 'expiry_date' => '2026-12-12']);
        $this->item($this->product('Speck', ['package_description' => null]), ['count' => 3, 'counts_pieces' => false, 'expiry_date' => '2026-12-13']);
        $this->item($this->product('Salt', ['package_description' => null]), ['count' => 1, 'counts_pieces' => false, 'expiry_date' => '2026-12-14']);

        $rows = collect($this->pantryAt()->places[0]['rows'])->keyBy('name');

        $this->assertSame('2 packs of 2 × 125 g', $rows['Yogurt']->quantity);
        $this->assertSame('2 packs of 2 × 125 g', $rows['Yogurt']->listQuantity);
        $this->assertSame('2 packs of 250 g', $rows['Ravioli']->quantity);
        $this->assertSame('4 x 20 cl', $rows['Juice']->quantity);
        $this->assertSame('3 packs', $rows['Speck']->quantity);
        $this->assertNull($rows['Salt']->quantity);

        App::setLocale('it');
        $rows = collect($this->pantryAt()->places[0]['rows'])->keyBy('name');

        $this->assertSame('2 confezioni da 2 × 125 g', $rows['Yogurt']->listQuantity);
        $this->assertSame('2 confezioni da 250 g', $rows['Ravioli']->listQuantity);
        $this->assertSame('3 confezioni', $rows['Speck']->listQuantity);
    }
}
