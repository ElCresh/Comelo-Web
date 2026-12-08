<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\ChangesFromOff;
use App\Models\OffDeltaImport;
use App\Models\OffProduct;
use App\Models\OffProductChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OffChangesPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function change(string $barcode, string $field, ?string $old, ?string $new, string $source = 'delta', string $at = '2026-12-08 10:00:00'): OffProductChange
    {
        return OffProductChange::create([
            'barcode' => $barcode, 'field' => $field, 'old_value' => $old, 'new_value' => $new,
            'source' => $source, 'off_modified_at' => $at, 'recorded_at' => $at,
        ]);
    }

    private function product(string $barcode): OffProduct
    {
        return OffProduct::create(['barcode' => $barcode, 'found' => true, 'data' => ['product_name' => 'Skyr'], 'fetched_at' => now()]);
    }

    public function test_non_admins_get_404(): void
    {
        auth()->logout();

        $this->actingAs(User::factory()->create())->get('/admin/off-changes')->assertNotFound();
    }

    public function test_lists_changes_newest_first_with_field_before_after_source_and_date(): void
    {
        $old = $this->change('8000000000011', 'brands', 'Old brand', 'Older brand', 'reload', '2026-12-01 09:00:00');
        $new = $this->change('8000000000028', 'quantity', '100 g', '125 g', 'delta', '2026-12-08 10:00:00');

        Livewire::test(ChangesFromOff::class)
            ->assertCanSeeTableRecords([$new, $old], inOrder: true)
            ->assertSee('Brand')
            ->assertSee('125 g')
            ->assertSee('100 g')
            ->assertSee('Daily file')
            ->assertSee('Reload')
            ->assertSee('8 Dec');
    }

    public function test_filters_by_field_and_source(): void
    {
        $brand = $this->change('8000000000011', 'brands', 'a', 'b', 'delta');
        $quantity = $this->change('8000000000028', 'quantity', 'a', 'b', 'reload');
        $found = $this->change('8000000000035', 'quantity', null, '1 kg', 'found');

        Livewire::test(ChangesFromOff::class)
            ->filterTable('field', 'quantity')
            ->assertCanSeeTableRecords([$quantity, $found])
            ->assertCanNotSeeTableRecords([$brand])
            ->filterTable('source', 'found')
            ->assertCanSeeTableRecords([$found])
            ->assertCanNotSeeTableRecords([$quantity, $brand]);
    }

    public function test_links_to_the_product(): void
    {
        $this->product('8000000000011');
        $this->change('8000000000011', 'brands', 'a', 'b');

        $this->get('/admin/off-changes')->assertOk()->assertSee('/admin/off-products/8000000000011', false);
    }

    public function test_shows_the_latest_imports_with_counts(): void
    {
        OffDeltaImport::create([
            'file' => 'openfoodfacts_products_1000_2000.json.gz',
            'starts_at' => '2026-12-07 00:00:00', 'ends_at' => '2026-12-08 00:00:00', 'imported_at' => '2026-12-08 08:30:00',
            'products_read' => 4321, 'products_updated' => 17, 'products_found' => 3, 'households_queued' => 9,
        ]);

        $this->get('/admin/off-changes')
            ->assertOk()
            ->assertSee('openfoodfacts_products_1000_2000.json.gz')
            ->assertSee('4,321')
            ->assertSeeInOrder(['Read', 'Updated', 'Found', 'Households queued', '4,321', '17', '3', '9']);
    }

    public function test_tab_is_in_the_navigation(): void
    {
        $this->get('/admin/off-products')->assertOk()->assertSee('Changes from OFF');
    }

    public function test_product_view_shows_its_history(): void
    {
        $this->product('8000000000011');
        $this->change('8000000000011', 'brands', 'Old brand', 'New brand', 'reload');
        $this->change('8000000000028', 'brands', 'Other', 'Other 2');

        $this->get('/admin/off-products/8000000000011')
            ->assertOk()
            ->assertSee('History')
            ->assertSee('Old brand')
            ->assertSee('New brand')
            ->assertSee('Reload')
            ->assertDontSee('Other 2');
    }

    public function test_product_view_without_history_says_so(): void
    {
        $this->product('8000000000011');

        $this->get('/admin/off-products/8000000000011')->assertOk()->assertSee('No changes recorded yet.');
    }
}
