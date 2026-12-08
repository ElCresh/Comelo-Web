<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\UnknownBarcodes;
use App\Filament\Pages\OffContributions;
use App\Models\Household;
use App\Models\OffContribution;
use App\Models\OffProduct;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OffContributionsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($this->admin);
    }

    private function unknown(string $barcode, int $households = 1): void
    {
        OffProduct::create(['barcode' => $barcode, 'found' => false, 'data' => null, 'fetched_at' => now()]);

        for ($i = 0; $i < $households; $i++) {
            Product::factory()->create(['household_id' => Household::factory()->create()->id, 'barcode' => $barcode]);
        }
    }

    public function test_non_admin_gets_404(): void
    {
        auth()->logout();

        $this->actingAs(User::factory()->create())->get('/admin/off-contributions')->assertNotFound();
    }

    public function test_admin_opens_the_page(): void
    {
        $this->unknown('8000000000011');

        $this->get('/admin/off-contributions')->assertOk()->assertSee('8000000000011');
    }

    public function test_tab_counts_the_codes_waiting_for_a_choice(): void
    {
        $this->unknown('8000000000011', 2);
        $this->unknown('8000000000028');
        $this->unknown('8000000000035');
        OffContribution::create(['barcode' => '8000000000035', 'status' => OffContribution::DISCARDED, 'decided_by' => $this->admin->id, 'decided_at' => now()]);

        $this->assertSame('2', OffContributions::getNavigationBadge());
        $this->get('/admin/off-products')
            ->assertOk()
            ->assertSeeInOrder(['To send to OFF', 'admin-tab__count', 'title="Codes waiting for a choice"', '>2<'], false);
    }

    public function test_tab_has_no_count_when_nothing_waits(): void
    {
        $this->assertNull(OffContributions::getNavigationBadge());
    }

    public function test_sorted_by_household_count_descending(): void
    {
        $this->unknown('8000000000011', 1);
        $this->unknown('8000000000028', 3);
        $this->unknown('8000000000035', 2);

        Livewire::test(OffContributions::class)
            ->assertCanSeeTableRecords(OffProduct::whereIn('barcode', ['8000000000028', '8000000000035', '8000000000011'])->get()->sortByDesc(fn ($p) => ['8000000000011' => 1, '8000000000028' => 3, '8000000000035' => 2][$p->barcode]), inOrder: true);
    }

    public function test_marks_to_send_with_a_note(): void
    {
        $this->unknown('8000000000011');

        Livewire::test(OffContributions::class)
            ->callAction(TestAction::make('to_send')->table(OffProduct::find('8000000000011')), ['note' => 'Photos needed']);

        $row = OffContribution::find('8000000000011');
        $this->assertSame('to_send', $row->status);
        $this->assertSame($this->admin->id, $row->decided_by);
        $this->assertNotNull($row->decided_at);
        $this->assertSame('Photos needed', $row->note);
    }

    public function test_discards_and_resets(): void
    {
        $this->unknown('8000000000011');
        $record = OffProduct::find('8000000000011');

        $page = Livewire::test(OffContributions::class)
            ->callAction(TestAction::make('discard')->table($record), []);

        $this->assertSame('discarded', OffContribution::find('8000000000011')->status);

        $page->callAction(TestAction::make('reset')->table($record));

        $this->assertNull(OffContribution::find('8000000000011'));
    }

    public function test_deciding_again_replaces_the_decision(): void
    {
        $this->unknown('8000000000011');
        $record = OffProduct::find('8000000000011');

        Livewire::test(OffContributions::class)
            ->callAction(TestAction::make('to_send')->table($record), ['note' => 'a'])
            ->callAction(TestAction::make('discard')->table($record), []);

        $this->assertSame(1, OffContribution::count());
        $this->assertSame('discarded', OffContribution::find('8000000000011')->status);
        $this->assertNull(OffContribution::find('8000000000011')->note);
    }

    public function test_status_filter_on_the_page(): void
    {
        $this->unknown('8000000000011');
        $this->unknown('8000000000028');
        OffContribution::create(['barcode' => '8000000000028', 'status' => 'to_send', 'decided_by' => $this->admin->id, 'decided_at' => now()]);

        Livewire::test(OffContributions::class)
            ->filterTable('status', 'pending')
            ->assertCanSeeTableRecords(OffProduct::whereIn('barcode', ['8000000000011'])->get())
            ->assertCanNotSeeTableRecords(OffProduct::whereIn('barcode', ['8000000000028'])->get());
    }

    public function test_page_shows_no_household_data(): void
    {
        $household = Household::factory()->create(['name' => 'Casa Segreta']);
        OffProduct::create(['barcode' => '8000000000011', 'found' => false, 'data' => null, 'fetched_at' => now()]);
        Product::factory()->create(['household_id' => $household->id, 'barcode' => '8000000000011', 'name' => 'Pasta Rossi']);

        $this->get('/admin/off-contributions')->assertOk()->assertDontSee('Casa Segreta')->assertDontSee($household->id);
    }

    public function test_searches_and_sorts_ascending(): void
    {
        $this->unknown('8000000000011', 2);
        $this->unknown('8000000000028', 1);

        Livewire::test(OffContributions::class)
            ->sortTable('household_count', 'asc')
            ->assertCanSeeTableRecords(OffProduct::orderBy('barcode', 'desc')->get(), inOrder: true)
            ->searchTable('0028')
            ->assertCanSeeTableRecords(OffProduct::whereKey('8000000000028')->get())
            ->assertCanNotSeeTableRecords(OffProduct::whereKey('8000000000011')->get());
    }

    public function test_opens_the_typed_values_modal(): void
    {
        $this->unknown('8000000000011');
        Product::where('barcode', '8000000000011')->update(['name' => 'Pasta Rossi']);
        $record = OffProduct::find('8000000000011');

        Livewire::test(OffContributions::class)
            ->mountAction(TestAction::make('values')->table($record))
            ->assertActionMounted(TestAction::make('values')->table($record));

        $html = view('filament.admin.unknown-barcode-values', ['values' => UnknownBarcodes::values('8000000000011')])->render();

        $this->assertStringContainsString('Pasta Rossi', $html);
    }
}
