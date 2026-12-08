<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\OffCacheResult;
use App\Domain\OpenFoodFacts\OffCacheUpdate;
use App\Models\OffProduct;
use App\Models\OffProductChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OffCacheUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const BARCODE = '8076809513753';

    /**
     * @param  array<string, mixed>  $data
     */
    private function cached(array $data = [], bool $found = true): OffProduct
    {
        return OffProduct::create([
            'barcode' => self::BARCODE,
            'found' => $found,
            'data' => $found ? array_merge(['product_name' => 'Joghurt', 'brands' => 'LIDL', 'last_modified_t' => 1000], $data) : null,
            'fetched_at' => now()->subDays(10),
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function document(array $extra = []): array
    {
        return array_merge(['code' => self::BARCODE, 'product_name' => 'Joghurt', 'brands' => 'LIDL', 'last_modified_t' => 2000], $extra);
    }

    public function test_newer_document_updates_data_and_fetched_at(): void
    {
        $product = $this->cached();
        $admin = User::factory()->create();
        $product->forceFill(['overrides' => ['brands' => ['value' => 'Milbona', 'off_value' => 'LIDL', 'by' => $admin->id, 'at' => now()->toIso8601String()]], 'reviewed_at' => now(), 'reviewed_by' => $admin->id])->save();

        $result = (new OffCacheUpdate)->apply($product, $this->document(['brands' => 'Lidl Italia']), 'delta');

        $this->assertSame(OffCacheResult::Updated, $result);
        $fresh = OffProduct::find(self::BARCODE);
        $this->assertSame('Lidl Italia', $fresh->data['brands']);
        $this->assertSame(2000, $fresh->data['last_modified_t']);
        $this->assertTrue($fresh->fetched_at->isToday());
        $this->assertSame('Milbona', $fresh->overrides['brands']['value']);
    }

    private function ratified(): OffProduct
    {
        $product = $this->cached();
        $admin = User::factory()->create();
        $product->forceFill(['reviewed_at' => now(), 'reviewed_by' => $admin->id])->save();

        return $product;
    }

    public function test_ratification_drops_when_a_correctable_field_changes(): void
    {
        $product = $this->ratified();

        $result = (new OffCacheUpdate)->apply($product, $this->document(['brands' => 'Milbona']), 'delta');

        $this->assertSame(OffCacheResult::Updated, $result);
        $fresh = OffProduct::find(self::BARCODE);
        $this->assertNull($fresh->reviewed_at);
        $this->assertNull($fresh->reviewed_by);
    }

    public function test_ratification_stays_when_correctable_fields_do_not_change(): void
    {
        $product = $this->ratified();
        $reviewer = $product->reviewed_by;

        $result = (new OffCacheUpdate)->apply($product, $this->document(['ingredients_text' => 'milk']), 'delta');

        $this->assertSame(OffCacheResult::Unchanged, $result);
        $fresh = OffProduct::find(self::BARCODE);
        $this->assertNotNull($fresh->reviewed_at);
        $this->assertSame($reviewer, $fresh->reviewed_by);
    }

    public function test_older_document_keeps_the_ratification(): void
    {
        $product = $this->ratified();

        $result = (new OffCacheUpdate)->apply($product, $this->document(['brands' => 'Milbona', 'last_modified_t' => 500]), 'delta');

        $this->assertSame(OffCacheResult::Older, $result);
        $fresh = OffProduct::find(self::BARCODE);
        $this->assertNotNull($fresh->reviewed_at);
        $this->assertNotNull($fresh->reviewed_by);
    }

    public function test_older_document_is_ignored(): void
    {
        $product = $this->cached();

        foreach ([1000, 500] as $modified) {
            $result = (new OffCacheUpdate)->apply($product, $this->document(['brands' => 'Other', 'last_modified_t' => $modified]), 'delta');

            $this->assertSame(OffCacheResult::Older, $result);
        }
        $this->assertSame('LIDL', OffProduct::find(self::BARCODE)->data['brands']);
        $this->assertSame(0, OffProductChange::count());
    }

    public function test_data_without_last_modified_t_is_always_older(): void
    {
        $product = OffProduct::create(['barcode' => self::BARCODE, 'found' => true, 'data' => ['product_name' => 'Joghurt', 'brands' => 'LIDL'], 'fetched_at' => now()->subDays(10)]);

        $result = (new OffCacheUpdate)->apply($product, $this->document(['brands' => 'Milbona', 'last_modified_t' => 1]), 'delta');

        $this->assertSame(OffCacheResult::Updated, $result);
        $this->assertSame('Milbona', OffProduct::find(self::BARCODE)->data['brands']);
    }

    public function test_same_document_twice_changes_nothing(): void
    {
        $product = $this->cached();
        $document = $this->document(['brands' => 'Milbona']);

        $first = (new OffCacheUpdate)->apply($product, $document, 'delta');
        $second = (new OffCacheUpdate)->apply($product, $document, 'delta');

        $this->assertSame(OffCacheResult::Updated, $first);
        $this->assertSame(OffCacheResult::Older, $second);
        $this->assertSame(1, OffProductChange::count());
    }

    public function test_one_history_row_per_changed_field(): void
    {
        $product = $this->cached(['packagings' => [['shape' => 'en:bottle']]]);

        $result = (new OffCacheUpdate)->apply($product, $this->document([
            'brands' => 'Milbona',
            'packagings' => [['shape' => 'en:jar']],
        ]), 'delta');

        $this->assertSame(OffCacheResult::Updated, $result);
        $changes = OffProductChange::orderBy('field')->get();
        $this->assertSame(['brands', 'shape'], $changes->pluck('field')->all());
        $brands = $changes[0];
        $this->assertSame('LIDL', $brands->old_value);
        $this->assertSame('Milbona', $brands->new_value);
        $this->assertSame('delta', $brands->source);
        $this->assertSame(2000, $brands->off_modified_at->timestamp);
        $this->assertSame(self::BARCODE, $brands->barcode);
        $this->assertNotNull($brands->recorded_at);
        $shape = $changes[1];
        $this->assertSame('bottle', $shape->old_value);
        $this->assertSame('jar', $shape->new_value);
    }

    public function test_unused_fields_change_no_history(): void
    {
        $product = $this->cached();

        $result = (new OffCacheUpdate)->apply($product, $this->document(['ingredients_text' => 'milk']), 'delta');

        $this->assertSame(OffCacheResult::Unchanged, $result);
        $this->assertSame(0, OffProductChange::count());
        $data = OffProduct::find(self::BARCODE)->data;
        $this->assertSame(2000, $data['last_modified_t']);
        $this->assertArrayNotHasKey('ingredients_text', $data);
    }

    public function test_not_found_becomes_found(): void
    {
        $product = $this->cached(found: false);

        $result = (new OffCacheUpdate)->apply($product, $this->document(['product_name_it' => 'Yogurt']), 'delta');

        $this->assertSame(OffCacheResult::Found, $result);
        $fresh = OffProduct::find(self::BARCODE);
        $this->assertTrue($fresh->found);
        $this->assertTrue($fresh->fetched_at->isToday());
        $changes = OffProductChange::orderBy('field')->get();
        $this->assertSame(['brands', 'product_name', 'product_name_it'], $changes->pluck('field')->all());
        $this->assertSame(['found'], $changes->pluck('source')->unique()->all());
        $this->assertSame([null], $changes->pluck('old_value')->unique()->all());
    }

    public function test_contributor_data_is_not_stored(): void
    {
        $product = $this->cached();

        (new OffCacheUpdate)->apply($product, $this->document(['brands' => 'Milbona', 'creator' => 'someone', 'last_editor' => 'other', 'editors_tags' => ['someone']]), 'delta');

        $data = OffProduct::find(self::BARCODE)->data;
        $this->assertArrayNotHasKey('creator', $data);
        $this->assertArrayNotHasKey('last_editor', $data);
        $this->assertArrayNotHasKey('editors_tags', $data);
    }

    public function test_a_row_deleted_meanwhile_is_left_alone(): void
    {
        $product = $this->cached();
        OffProduct::whereKey(self::BARCODE)->delete();

        $result = (new OffCacheUpdate)->apply($product, $this->document(['brands' => 'Milbona']), 'delta');

        $this->assertSame(OffCacheResult::Unchanged, $result);
        $this->assertNull(OffProduct::find(self::BARCODE));
        $this->assertSame(0, OffProductChange::count());
    }
}
