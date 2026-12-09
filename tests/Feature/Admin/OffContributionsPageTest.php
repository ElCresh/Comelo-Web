<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\UnknownBarcodes;
use App\Domain\OpenFoodFacts\SendOffContribution;
use App\Filament\Pages\OffContributions;
use App\Models\Household;
use App\Models\OffContribution;
use App\Models\OffProduct;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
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

    private function withOffAccount(): void
    {
        config(['comelo.off_write.user' => 'comelo-bot', 'comelo.off_write.password' => 'secret-off-password']);
    }

    private function decided(string $barcode, string $status, array $attributes = []): OffContribution
    {
        return OffContribution::create(['barcode' => $barcode, 'status' => $status, 'decided_by' => $this->admin->id, 'decided_at' => now(), ...$attributes]);
    }

    public function test_send_is_offered_only_with_credentials_and_for_codes_to_send(): void
    {
        $this->unknown('8000000000011');
        $this->unknown('8000000000028');
        $this->decided('8000000000028', OffContribution::TO_SEND);
        $pending = OffProduct::find('8000000000011');
        $toSend = OffProduct::find('8000000000028');

        Livewire::test(OffContributions::class)
            ->assertActionHidden(TestAction::make('send')->table($toSend));

        $this->withOffAccount();

        Livewire::test(OffContributions::class)
            ->assertActionVisible(TestAction::make('send')->table($toSend))
            ->assertActionHidden(TestAction::make('send')->table($pending))
            ->assertActionHidden(TestAction::make('retry')->table($toSend));
    }

    public function test_the_form_starts_from_the_most_common_values_and_shows_the_odbl_notice(): void
    {
        $this->withOffAccount();
        $this->unknown('8000000000011', 3);
        $products = Product::where('barcode', '8000000000011')->orderBy('id')->get();
        $products[0]->update(['name' => 'Spaghetti', 'brand' => 'Rossi', 'package_description' => '500 g']);
        $products[1]->update(['name' => 'Pasta Rossi', 'brand' => 'Rossi', 'package_description' => '1 kg']);
        $products[2]->update(['name' => 'Pasta Rossi', 'brand' => null, 'package_description' => '1 kg']);
        $this->decided('8000000000011', OffContribution::TO_SEND);
        $record = OffProduct::find('8000000000011');

        Livewire::test(OffContributions::class)
            ->mountAction(TestAction::make('send')->table($record))
            ->assertSchemaStateSet(['name' => 'Pasta Rossi', 'lang' => 'en', 'brand' => 'Rossi', 'quantity' => '1 kg'], 'mountedActionSchema0')
            ->assertMountedActionModalSee('The data you send becomes public on Open Food Facts (ODbL licence). Check that it contains nothing about a person.')
            ->assertMountedActionModalSee('Spaghetti');
    }

    public function test_sending_queues_the_job_with_the_reviewed_values(): void
    {
        Queue::fake();
        $this->withOffAccount();
        $this->unknown('8000000000011');
        Product::where('barcode', '8000000000011')->update(['name' => 'Pasta', 'brand' => 'Rossi']);
        $this->decided('8000000000011', OffContribution::TO_SEND, ['error' => 'old', 'write_attempted_at' => now()]);

        Livewire::test(OffContributions::class)
            ->callAction(TestAction::make('send')->table(OffProduct::find('8000000000011')), ['name' => '  Pasta Rossi  ', 'lang' => 'it', 'brand' => 'Rossi', 'quantity' => '  '])
            ->assertHasNoActionErrors()
            ->assertNotified('Queued for sending.');

        $row = OffContribution::find('8000000000011');
        $this->assertSame(OffContribution::QUEUED, $row->status);
        // A JSON column keeps its keys in no particular order on MySQL.
        $this->assertEqualsCanonicalizing(['name' => 'Pasta Rossi', 'lang' => 'it', 'brand' => 'Rossi', 'quantity' => null], $row->sent_values);
        $this->assertSame($this->admin->id, $row->decided_by);
        $this->assertNull($row->error);
        $this->assertNull($row->write_attempted_at);
        Queue::assertPushed(SendOffContribution::class, fn (SendOffContribution $job): bool => $job->barcode === '8000000000011');
    }

    public function test_a_second_send_of_a_queued_code_dispatches_nothing(): void
    {
        Queue::fake();
        $this->withOffAccount();
        $this->unknown('8000000000011');
        $this->decided('8000000000011', OffContribution::TO_SEND);
        $record = OffProduct::find('8000000000011');

        // Two pages opened while the code was still to send.
        $first = Livewire::test(OffContributions::class)->mountAction(TestAction::make('send')->table($record));
        $second = Livewire::test(OffContributions::class)->mountAction(TestAction::make('send')->table($record));

        $first->setActionData(['name' => 'First', 'lang' => 'en'])->callMountedAction()->assertNotified('Queued for sending.');
        $second->setActionData(['name' => 'Second', 'lang' => 'en'])->callMountedAction();

        Queue::assertPushed(SendOffContribution::class, 1);
        $this->assertSame('First', OffContribution::find('8000000000011')->sent_values['name']);
    }

    public function test_only_one_of_two_claims_queues_the_code(): void
    {
        $this->decided('8000000000011', OffContribution::TO_SEND);
        $values = ['name' => 'Pasta', 'lang' => 'en', 'brand' => null, 'quantity' => null];

        $this->assertTrue(OffContribution::claimForSending('8000000000011', OffContribution::TO_SEND, $values, $this->admin->id));
        $this->assertFalse(OffContribution::claimForSending('8000000000011', OffContribution::TO_SEND, ['name' => 'Other'] + $values, $this->admin->id));
        $this->assertFalse(OffContribution::claimForSending('8000000000011', OffContribution::FAILED, ['name' => 'Other'] + $values, $this->admin->id));

        $row = OffContribution::find('8000000000011');
        $this->assertSame(OffContribution::QUEUED, $row->status);
        $this->assertSame('Pasta', $row->sent_values['name']);
    }

    public function test_the_page_says_when_the_code_is_already_being_sent(): void
    {
        Queue::fake();
        $this->withOffAccount();
        $this->unknown('8000000000011');
        $this->decided('8000000000011', OffContribution::TO_SEND);

        $page = Livewire::test(OffContributions::class)
            ->mountAction(TestAction::make('send')->table(OffProduct::find('8000000000011')))
            ->setActionData(['name' => 'Second', 'lang' => 'en']);

        // Another request queues the code after this one has checked that it is still to send:
        // the claim runs after the last read of the row, before the update of the page.
        $reads = 0;
        DB::listen(function (QueryExecuted $query) use (&$reads): void {
            if (preg_match('/^select [`"]off_products[`"]/', $query->sql) === 1 && ++$reads === 2) {
                OffContribution::whereKey('8000000000011')->update(['status' => OffContribution::QUEUED]);
            }
        });

        $page->callMountedAction()->assertNotified('This code is already being sent.');

        Queue::assertNothingPushed();
    }

    public function test_a_name_is_required(): void
    {
        Queue::fake();
        $this->withOffAccount();
        $this->unknown('8000000000011');
        $this->decided('8000000000011', OffContribution::TO_SEND);

        Livewire::test(OffContributions::class)
            ->callAction(TestAction::make('send')->table(OffProduct::find('8000000000011')), ['name' => '', 'lang' => 'en'])
            ->assertHasActionErrors(['name' => 'required']);

        $this->assertSame(OffContribution::TO_SEND, OffContribution::find('8000000000011')->status);
        Queue::assertNothingPushed();
    }

    public function test_retry_starts_from_the_values_sent_before(): void
    {
        Queue::fake();
        $this->withOffAccount();
        $this->unknown('8000000000011');
        Product::where('barcode', '8000000000011')->update(['name' => 'Typed name']);
        $this->decided('8000000000011', OffContribution::FAILED, [
            'sent_values' => ['name' => 'Pasta Rossi', 'lang' => 'es', 'brand' => 'Rossi', 'quantity' => '500 g'],
            'error' => 'Refused by Open Food Facts',
        ]);
        $record = OffProduct::find('8000000000011');

        Livewire::test(OffContributions::class)
            ->assertActionHidden(TestAction::make('send')->table($record))
            ->assertActionVisible(TestAction::make('retry')->table($record))
            ->mountAction(TestAction::make('retry')->table($record))
            ->assertSchemaStateSet(['name' => 'Pasta Rossi', 'lang' => 'es', 'brand' => 'Rossi', 'quantity' => '500 g'], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $row = OffContribution::find('8000000000011');
        $this->assertSame(OffContribution::QUEUED, $row->status);
        $this->assertNull($row->error);
        Queue::assertPushed(SendOffContribution::class);
    }

    public function test_reset_is_hidden_while_queued_or_after_sending(): void
    {
        $this->withOffAccount();
        $statuses = [
            '8000000000011' => OffContribution::QUEUED,
            '8000000000028' => OffContribution::SENT,
            '8000000000035' => OffContribution::ALREADY_ON_OFF,
            '8000000000042' => OffContribution::FAILED,
            '8000000000059' => OffContribution::DISCARDED,
        ];

        foreach ($statuses as $barcode => $status) {
            $this->unknown($barcode);
            $this->decided($barcode, $status);
        }

        $page = Livewire::test(OffContributions::class);

        foreach (['8000000000011', '8000000000028', '8000000000035'] as $barcode) {
            $record = OffProduct::find($barcode);
            $page->assertActionHidden(TestAction::make('reset')->table($record))
                ->assertActionHidden(TestAction::make('to_send')->table($record))
                ->assertActionHidden(TestAction::make('discard')->table($record));
        }

        $page->assertActionVisible(TestAction::make('reset')->table(OffProduct::find('8000000000042')))
            ->assertActionVisible(TestAction::make('reset')->table(OffProduct::find('8000000000059')));
    }

    public function test_the_sent_filter_lists_codes_that_off_knows_now(): void
    {
        $this->unknown('8000000000011');
        OffProduct::whereKey('8000000000011')->update(['found' => true]);
        $this->decided('8000000000011', OffContribution::SENT, [
            'sent_values' => ['name' => 'Pasta Rossi', 'lang' => 'it', 'brand' => 'Rossi', 'quantity' => '500 g'],
            'sent_at' => now(),
        ]);
        $this->unknown('8000000000028');
        $sent = OffProduct::whereKey('8000000000011')->get();
        $other = OffProduct::whereKey('8000000000028')->get();

        Livewire::test(OffContributions::class)
            ->assertCanNotSeeTableRecords($sent)
            ->assertCanSeeTableRecords($other)
            ->filterTable('status', UnknownBarcodes::SENT_FILTER)
            ->assertCanSeeTableRecords($sent)
            ->assertCanNotSeeTableRecords($other)
            ->filterTable('status', OffContribution::TO_SEND)
            ->assertCanNotSeeTableRecords($sent)
            ->filterTable('status', UnknownBarcodes::SENT_FILTER)
            ->mountAction(TestAction::make('sent_values')->table($sent->first()))
            ->assertMountedActionModalSee('Pasta Rossi')
            ->assertMountedActionModalSee($this->admin->name);
    }

    public function test_the_error_of_a_failed_send_shows_on_the_badge(): void
    {
        $this->unknown('8000000000011');
        $this->decided('8000000000011', OffContribution::FAILED, ['error' => 'Refused by Open Food Facts']);

        $this->get('/admin/off-contributions')->assertOk()->assertSee('Refused by Open Food Facts');
    }

    public function test_fields_ignored_by_off_show_for_a_sent_code(): void
    {
        $this->unknown('8000000000011');
        OffProduct::whereKey('8000000000011')->update(['found' => true]);
        $this->decided('8000000000011', OffContribution::SENT, [
            'sent_values' => ['name' => 'Pasta Rossi', 'lang' => 'it', 'brand' => null, 'quantity' => '5 kgg'],
            'sent_at' => now(),
            'error' => 'Invalid quantity <b>(quantity)</b>',
        ]);

        Livewire::test(OffContributions::class)
            ->filterTable('status', UnknownBarcodes::SENT_FILTER)
            ->assertSee('Invalid quantity')
            ->mountAction(TestAction::make('sent_values')->table(OffProduct::find('8000000000011')))
            ->assertMountedActionModalSee('Ignored by Open Food Facts')
            ->assertMountedActionModalSeeHtml('Invalid quantity &lt;b&gt;(quantity)&lt;/b&gt;');
    }

    public function test_a_code_stuck_in_the_queue_can_be_retried_after_two_hours(): void
    {
        Queue::fake();
        $this->withOffAccount();
        $this->unknown('8000000000011');
        $this->unknown('8000000000028');
        $this->decided('8000000000011', OffContribution::QUEUED, [
            'decided_at' => now()->subHours(2)->subMinute(),
            'sent_values' => ['name' => 'Pasta Rossi', 'lang' => 'it', 'brand' => 'Rossi', 'quantity' => null],
            'write_attempted_at' => now()->subHours(2),
        ]);
        $this->decided('8000000000028', OffContribution::QUEUED, ['decided_at' => now()->subHour()]);
        $stale = OffProduct::find('8000000000011');

        Livewire::test(OffContributions::class)
            ->assertActionHidden(TestAction::make('retry')->table(OffProduct::find('8000000000028')))
            ->assertActionVisible(TestAction::make('retry')->table($stale))
            ->mountAction(TestAction::make('retry')->table($stale))
            ->assertSchemaStateSet(['name' => 'Pasta Rossi', 'lang' => 'it', 'brand' => 'Rossi'], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Queued for sending.');

        $row = OffContribution::find('8000000000011');
        $this->assertSame(OffContribution::QUEUED, $row->status);
        $this->assertTrue($row->decided_at->isAfter(now()->subMinute()));
        $this->assertNotNull($row->write_attempted_at);
        Queue::assertPushed(SendOffContribution::class, 1);

        $values = ['name' => 'Pasta', 'lang' => 'en', 'brand' => null, 'quantity' => null];
        $this->assertFalse(OffContribution::claimForSending('8000000000028', OffContribution::QUEUED, $values, $this->admin->id));
        $this->assertFalse(OffContribution::claimForSending('8000000000011', OffContribution::QUEUED, $values, $this->admin->id));
    }

    public function test_retrying_a_failed_send_keeps_the_time_of_the_earlier_write(): void
    {
        $values = ['name' => 'Pasta', 'lang' => 'en', 'brand' => null, 'quantity' => null];
        $this->decided('8000000000011', OffContribution::FAILED, ['write_attempted_at' => now()->subDay()]);
        $this->decided('8000000000028', OffContribution::TO_SEND, ['write_attempted_at' => now()->subDay()]);

        $this->assertTrue(OffContribution::claimForSending('8000000000011', OffContribution::FAILED, $values, $this->admin->id));
        $this->assertTrue(OffContribution::claimForSending('8000000000028', OffContribution::TO_SEND, $values, $this->admin->id));

        $this->assertNotNull(OffContribution::find('8000000000011')->write_attempted_at);
        $this->assertNull(OffContribution::find('8000000000028')->write_attempted_at);
    }

    public function test_sent_codes_offer_only_the_sent_values(): void
    {
        $this->unknown('8000000000011');
        $this->unknown('8000000000028');
        $this->decided('8000000000011', OffContribution::SENT, ['sent_at' => now()]);
        $this->decided('8000000000028', OffContribution::ALREADY_ON_OFF);
        $this->unknown('8000000000035');

        $page = Livewire::test(OffContributions::class)
            ->assertActionVisible(TestAction::make('values')->table(OffProduct::find('8000000000035')));

        foreach (['8000000000011', '8000000000028'] as $barcode) {
            $page->assertActionHidden(TestAction::make('values')->table(OffProduct::find($barcode)))
                ->assertActionVisible(TestAction::make('sent_values')->table(OffProduct::find($barcode)));
        }
    }

    public function test_a_code_already_on_off_says_who_checked_it_and_no_sending_time(): void
    {
        $this->unknown('8000000000011');
        $this->decided('8000000000011', OffContribution::ALREADY_ON_OFF, [
            'decided_at' => now()->setDate(2026, 3, 4)->setTime(10, 20),
            'sent_values' => ['name' => 'Pasta Rossi', 'lang' => 'it', 'brand' => null, 'quantity' => null],
        ]);

        Livewire::test(OffContributions::class)
            ->filterTable('status', UnknownBarcodes::SENT_FILTER)
            ->mountAction(TestAction::make('sent_values')->table(OffProduct::find('8000000000011')))
            ->assertMountedActionModalSee('Checked by')
            ->assertMountedActionModalSee($this->admin->name)
            ->assertMountedActionModalDontSee('Sent by')
            ->assertMountedActionModalDontSee('4 Mar 2026');
    }

    /**
     * Makes the code queued right after the page has read the row for the action, as another
     * request sending it would.
     */
    private function queueDuringTheAction(string $barcode, int $atRead): void
    {
        $reads = 0;
        DB::listen(function (QueryExecuted $query) use (&$reads, $barcode, $atRead): void {
            if (preg_match('/^select [`"]off_products[`"]/', $query->sql) === 1 && ++$reads === $atRead) {
                OffContribution::whereKey($barcode)->update(['status' => OffContribution::QUEUED]);
            }
        });
    }

    public function test_a_decision_never_overwrites_a_code_being_sent(): void
    {
        $this->unknown('8000000000011');
        $this->decided('8000000000011', OffContribution::TO_SEND);

        $page = Livewire::test(OffContributions::class)
            ->mountAction(TestAction::make('discard')->table(OffProduct::find('8000000000011')));

        $this->queueDuringTheAction('8000000000011', 2);

        $page->callMountedAction()->assertNotified('This code is already being sent.');

        $this->assertSame(OffContribution::QUEUED, OffContribution::find('8000000000011')->status);
    }

    public function test_a_reset_never_deletes_a_code_being_sent(): void
    {
        $this->unknown('8000000000011');
        $this->decided('8000000000011', OffContribution::FAILED);

        $page = Livewire::test(OffContributions::class);
        $record = OffProduct::find('8000000000011');

        // The action reads the row twice to mount it and once more to run it.
        $this->queueDuringTheAction('8000000000011', 3);

        $page->callAction(TestAction::make('reset')->table($record))
            ->assertNotified('This code is already being sent.');

        $this->assertSame(OffContribution::QUEUED, OffContribution::find('8000000000011')?->status);
    }

    public function test_a_decision_on_a_new_code_creates_it(): void
    {
        $this->unknown('8000000000011');

        Livewire::test(OffContributions::class)
            ->callAction(TestAction::make('discard')->table(OffProduct::find('8000000000011')), ['note' => 'Not food'])
            ->assertNotified('Decision saved.');

        $row = OffContribution::find('8000000000011');
        $this->assertSame(OffContribution::DISCARDED, $row->status);
        $this->assertSame('Not food', $row->note);
        $this->assertSame($this->admin->id, $row->decided_by);
    }

    public function test_without_credentials_the_page_says_what_to_configure(): void
    {
        $message = 'Sending to Open Food Facts needs COMELO_OFF_WRITE_USER and COMELO_OFF_WRITE_PASSWORD in the server settings.';

        $this->get('/admin/off-contributions')->assertOk()->assertSee($message);

        $this->withOffAccount();

        $this->get('/admin/off-contributions')->assertOk()->assertDontSee($message)->assertDontSee('secret-off-password');
    }
}
