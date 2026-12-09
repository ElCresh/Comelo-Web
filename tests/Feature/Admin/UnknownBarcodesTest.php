<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\UnknownBarcodes;
use App\Models\Household;
use App\Models\OffContribution;
use App\Models\OffProduct;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnknownBarcodesTest extends TestCase
{
    use RefreshDatabase;

    private function unknown(string $barcode, bool $found = false): void
    {
        OffProduct::create(['barcode' => $barcode, 'found' => $found, 'data' => null, 'fetched_at' => now()]);
    }

    private function product(Household $household, string $barcode, array $attributes = []): Product
    {
        return Product::factory()->create(['household_id' => $household->id, 'barcode' => $barcode, ...$attributes]);
    }

    public function test_lists_barcodes_not_found_on_off(): void
    {
        $this->unknown('8000000000011');
        $this->product(Household::factory()->create(), '8000000000011');

        $rows = UnknownBarcodes::query(null)->get();

        $this->assertCount(1, $rows);
        $this->assertSame('8000000000011', $rows[0]->barcode);
        $this->assertSame(1, (int) $rows[0]->household_count);
    }

    public function test_ignores_deleted_households(): void
    {
        $this->unknown('8000000000011');
        $household = Household::factory()->create();
        $this->product($household, '8000000000011');
        $household->delete();

        $this->assertCount(0, UnknownBarcodes::query(null)->get());
    }

    public function test_ignores_barcodes_found_on_off(): void
    {
        $this->unknown('8000000000011', found: true);
        $this->product(Household::factory()->create(), '8000000000011');

        $this->assertCount(0, UnknownBarcodes::query(null)->get());
    }

    public function test_ignores_barcodes_without_a_cache_row(): void
    {
        $this->product(Household::factory()->create(), '8000000000011');

        $this->assertCount(0, UnknownBarcodes::query(null)->get());
    }

    public function test_counts_households_not_products(): void
    {
        $this->unknown('8000000000011');
        $this->product(Household::factory()->create(), '8000000000011');
        $this->product(Household::factory()->create(), '8000000000011');
        $deleted = Household::factory()->create();
        $this->product($deleted, '8000000000011');
        $deleted->delete();

        $rows = UnknownBarcodes::query(null)->get();

        $this->assertCount(1, $rows);
        $this->assertSame(2, (int) $rows[0]->household_count);
    }

    public function test_groups_typed_values_with_counts(): void
    {
        $this->unknown('8000000000011');
        $this->product(Household::factory()->create(), '8000000000011', ['name' => 'Pasta Rossi', 'brand' => 'Rossi', 'shape' => 'box']);
        $this->product(Household::factory()->create(), '8000000000011', ['name' => '  pasta rossi ', 'brand' => 'ROSSI', 'shape' => 'box']);
        $this->product(Household::factory()->create(), '8000000000011', ['name' => 'Spaghetti', 'package_description' => '500 g']);
        $other = Household::factory()->create();
        $this->product($other, '8000000000011', ['name' => 'Gone']);
        $other->delete();

        $values = UnknownBarcodes::values('8000000000011');

        $this->assertSame(['name', 'brand', 'package_description', 'shape'], array_keys($values));
        $this->assertCount(2, $values['name']);
        $this->assertSame(2, $values['name'][0]['count']);
        $this->assertSame('pasta rossi', mb_strtolower($values['name'][0]['value']));
        $this->assertSame(['value' => 'Spaghetti', 'count' => 1], $values['name'][1]);
        $this->assertSame(2, $values['brand'][0]['count']);
        $this->assertSame([['value' => '500 g', 'count' => 1]], $values['package_description']);
        $this->assertSame(2, $values['shape'][0]['count']);
    }

    public function test_status_filter(): void
    {
        foreach (['8000000000011', '8000000000028', '8000000000035'] as $barcode) {
            $this->unknown($barcode);
            $this->product(Household::factory()->create(), $barcode);
        }
        $admin = User::factory()->create(['is_admin' => true]);
        OffContribution::create(['barcode' => '8000000000028', 'status' => 'to_send', 'decided_by' => $admin->id, 'decided_at' => now()]);
        OffContribution::create(['barcode' => '8000000000035', 'status' => 'discarded', 'decided_by' => $admin->id, 'decided_at' => now()]);

        $this->assertSame(['8000000000011'], UnknownBarcodes::query('pending')->pluck('barcode')->all());
        $this->assertSame(['8000000000028'], UnknownBarcodes::query('to_send')->pluck('barcode')->all());
        $this->assertSame(['8000000000035'], UnknownBarcodes::query('discarded')->pluck('barcode')->all());
        $this->assertCount(3, UnknownBarcodes::query(null)->get());
    }

    public function test_nothing_identifies_a_household(): void
    {
        $this->unknown('8000000000011');
        $household = Household::factory()->create(['name' => 'Casa Segreta']);
        $this->product($household, '8000000000011', ['name' => 'Pasta']);

        $row = UnknownBarcodes::query(null)->get()->first();
        $json = json_encode([$row->toArray(), UnknownBarcodes::values('8000000000011')]);

        $this->assertEqualsCanonicalizing(['barcode', 'household_count', 'status'], array_keys($row->toArray()));
        $this->assertStringNotContainsString($household->id, $json);
        $this->assertStringNotContainsString('Casa Segreta', $json);
    }

    public function test_the_sent_filter_lists_sent_codes_even_when_off_knows_them(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->unknown('8000000000011', found: true);
        $this->product(Household::factory()->create(), '8000000000011');
        $this->product(Household::factory()->create(), '8000000000011');
        OffContribution::create(['barcode' => '8000000000011', 'status' => OffContribution::SENT, 'decided_by' => $admin->id, 'decided_at' => now()]);
        OffContribution::create(['barcode' => '8000000000028', 'status' => OffContribution::ALREADY_ON_OFF, 'decided_by' => $admin->id, 'decided_at' => now()]);
        $this->unknown('8000000000035');
        $this->product(Household::factory()->create(), '8000000000035');
        OffContribution::create(['barcode' => '8000000000035', 'status' => OffContribution::FAILED, 'decided_by' => $admin->id, 'decided_at' => now()]);

        $rows = UnknownBarcodes::query(UnknownBarcodes::SENT_FILTER)->orderBy('barcode')->get();

        $this->assertSame(['8000000000011', '8000000000028'], $rows->pluck('barcode')->all());
        $this->assertSame([2, 0], $rows->map(fn ($row): int => (int) $row->household_count)->all());
        $this->assertSame([OffContribution::SENT, OffContribution::ALREADY_ON_OFF], $rows->pluck('status')->all());
        $this->assertEqualsCanonicalizing(['barcode', 'household_count', 'status'], array_keys($rows[0]->toArray()));
        $this->assertSame(['8000000000035'], UnknownBarcodes::query(null)->pluck('barcode')->all());
    }
}
