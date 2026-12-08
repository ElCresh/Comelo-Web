<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\CompleteProducts;
use App\Domain\OpenFoodFacts\PropagateOffProducts;
use App\Models\Household;
use App\Models\OffDeltaImport;
use App\Models\OffProduct;
use App\Models\OffProductChange;
use App\Models\Product;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OffDailyUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private const BARCODE = '8076809513753';

    private const BASE = 'https://static.openfoodfacts.org/data/delta/';

    protected function setUp(): void
    {
        parent::setUp();

        config(['comelo.off_daily_updates' => true]);
        // 2026-12-08 09:00 UTC; the file of the day ends after 2026-12-08 00:00 UTC.
        Date::setTestNow('2026-12-08 09:00:00');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/off-delta'));
        parent::tearDown();
    }

    private function fileName(string $start, string $end): string
    {
        return 'openfoodfacts_products_'.Date::parse($start, 'UTC')->getTimestamp().'_'.Date::parse($end, 'UTC')->getTimestamp().'.json.gz';
    }

    /**
     * @param  list<string>  $names
     */
    private function index(array $names): void
    {
        Http::fake([self::BASE.'index.txt' => Http::response(implode("\n", $names)."\n")]);
    }

    /**
     * @param  list<string|array<string, mixed>>  $lines  Arrays are encoded as JSON, strings are used as they are.
     */
    private function file(string $name, array $lines): void
    {
        $body = implode("\n", array_map(fn ($l) => is_array($l) ? json_encode($l) : $l, $lines))."\n";
        Http::fake([self::BASE.$name => Http::response(gzencode($body))]);
    }

    private function cache(string $barcode = self::BARCODE, bool $found = true, array $data = [], ?string $fetchedAt = '2026-12-01 10:00:00'): OffProduct
    {
        return OffProduct::create([
            'barcode' => $barcode,
            'found' => $found,
            'data' => $found ? ['product_name_it' => 'Yogurt', 'brands' => 'Milbona', 'quantity' => '500 g', 'last_modified_t' => 1000, ...$data] : [],
            'fetched_at' => $fetchedAt,
        ]);
    }

    private function doc(string $code, array $extra = []): array
    {
        return ['code' => $code, 'product_name_it' => 'Yogurt greco', 'brands' => 'Milbona', 'quantity' => '500 g', 'last_modified_t' => 2000, 'creator' => 'someone', ...$extra];
    }

    private function runCommand(int $expected = 0): void
    {
        $this->artisan('comelo:off-daily-updates')->assertExitCode($expected);
    }

    private function dayFile(): string
    {
        return $this->fileName('2026-12-07 06:48:00', '2026-12-08 06:48:00');
    }

    public function test_disabled_does_nothing(): void
    {
        config(['comelo.off_daily_updates' => false]);
        $this->cache();
        Http::fake();

        $this->runCommand();

        Http::assertNothingSent();
    }

    public function test_empty_cache_downloads_nothing(): void
    {
        Http::fake();

        $this->runCommand();

        Http::assertNothingSent();
    }

    public function test_todays_file_already_imported_makes_no_request(): void
    {
        $this->cache();
        $name = $this->dayFile();
        OffDeltaImport::create(['file' => $name, 'starts_at' => '2026-12-07 06:48:00', 'ends_at' => '2026-12-08 06:48:00', 'imported_at' => '2026-12-08 08:00:00', 'products_read' => 1, 'products_updated' => 0, 'products_found' => 0, 'households_queued' => 0]);
        Http::fake();

        $this->runCommand();

        Http::assertNothingSent();
    }

    public function test_imports_missing_files_in_order(): void
    {
        $this->cache();
        $older = $this->fileName('2026-12-06 06:48:00', '2026-12-07 06:48:00');
        $newer = $this->dayFile();
        $this->index([$newer, $older]);
        $this->file($older, [$this->doc(self::BARCODE, ['last_modified_t' => 1500]), $this->doc('1111111111111')]);
        $this->file($newer, [$this->doc(self::BARCODE, ['brands' => 'Lidl']), $this->doc('2222222222222')]);

        $this->runCommand();

        $imports = OffDeltaImport::orderBy('starts_at')->get();
        $this->assertSame([$older, $newer], $imports->pluck('file')->all());
        $this->assertSame([2, 2], $imports->pluck('products_read')->all());
        $this->assertSame([1, 1], $imports->pluck('products_updated')->all());
        $this->assertSame([0, 0], $imports->pluck('products_found')->all());
        $this->assertSame('Lidl', OffProduct::find(self::BARCODE)->data['brands']);

        $downloads = collect(Http::recorded())->map(fn ($pair) => $pair[0]->url())->filter(fn ($u) => str_ends_with($u, '.gz'))->values()->all();
        $this->assertSame([self::BASE.$older, self::BASE.$newer], $downloads);
        $this->assertSame([], File::exists(storage_path('app/off-delta')) ? File::files(storage_path('app/off-delta')) : []);
    }

    public function test_sends_the_instance_user_agent(): void
    {
        config(['comelo.off_user_agent' => 'Comelo/test (http://example.test)']);
        $this->cache();
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [$this->doc(self::BARCODE)]);

        $this->runCommand();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '.gz') && $request->header('User-Agent') === ['Comelo/test (http://example.test)']);
    }

    public function test_first_run_starts_from_the_oldest_fetched_at(): void
    {
        $this->cache(fetchedAt: '2026-12-05 10:00:00');
        $this->cache('1111111111111', fetchedAt: '2026-12-07 10:00:00');
        $before = $this->fileName('2026-12-03 06:48:00', '2026-12-04 06:48:00');
        $edge = $this->fileName('2026-12-04 06:48:00', '2026-12-05 06:48:00');
        $first = $this->fileName('2026-12-05 06:48:00', '2026-12-06 06:48:00');
        $day = $this->dayFile();
        $this->index([$before, $edge, $first, $day]);
        $this->file($first, [$this->doc(self::BARCODE)]);
        $this->file($day, [$this->doc(self::BARCODE, ['last_modified_t' => 3000])]);

        $this->runCommand();

        $this->assertSame([$first, $day], OffDeltaImport::orderBy('starts_at')->pluck('file')->all());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), $before) || str_contains($request->url(), $edge));
    }

    public function test_files_skipped_on_the_first_run_are_never_requested_later(): void
    {
        $this->cache(fetchedAt: '2026-12-06 10:00:00');
        $old = $this->fileName('2026-12-04 06:48:00', '2026-12-05 06:48:00');
        $first = $this->fileName('2026-12-06 06:48:00', '2026-12-07 06:48:00');
        $day = $this->dayFile();
        $this->index([$day, $first, $old]);
        $this->file($first, [$this->doc(self::BARCODE)]);
        $this->file($day, [$this->doc(self::BARCODE, ['last_modified_t' => 3000])]);

        $this->runCommand();
        $this->assertSame([$first, $day], OffDeltaImport::orderBy('starts_at')->pluck('file')->all());

        Date::setTestNow('2026-12-09 09:00:00');
        $next = $this->fileName('2026-12-08 06:48:00', '2026-12-09 06:48:00');
        // A new fake: the first one would keep answering with the old index.
        Http::swap(new Factory);
        $this->index([$next, $day, $first, $old]);
        $this->file($next, [$this->doc(self::BARCODE, ['last_modified_t' => 4000])]);

        $this->runCommand();

        $this->assertSame([$first, $day, $next], OffDeltaImport::orderBy('starts_at')->pluck('file')->all());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), $old));
    }

    public function test_eight_digit_codes_match_the_normalized_cache(): void
    {
        $this->cache('0000020158408');
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [$this->doc('20158408')]);

        $this->runCommand();

        $this->assertSame('Yogurt greco', OffProduct::find('0000020158408')->data['product_name_it']);
        $this->assertSame(1, OffDeltaImport::first()->products_updated);
    }

    public function test_lines_of_codes_not_in_cache_are_not_decoded(): void
    {
        $this->cache();
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, ['{"code":"9999999999999","product_name": BROKEN', $this->doc(self::BARCODE)]);

        $this->runCommand();

        $import = OffDeltaImport::first();
        $this->assertSame(2, $import->products_read);
        $this->assertSame(1, $import->products_updated);
    }

    public function test_broken_line_is_skipped(): void
    {
        $this->cache();
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [
            '{"code":"'.self::BARCODE.'","product_name": BROKEN',
            '{"code":"abc","product_name":"x"}',
            '{"product_name":"no code"}',
            '{"code":"123","product_name":"short code"}',
            '{"code":"'.self::BARCODE.'"}',
            $this->doc(self::BARCODE),
        ]);

        $this->runCommand();

        $import = OffDeltaImport::first();
        $this->assertSame(6, $import->products_read);
        $this->assertSame('Yogurt greco', OffProduct::find(self::BARCODE)->data['product_name_it']);
    }

    public function test_decoded_code_must_match_the_line_code(): void
    {
        $this->cache();
        $name = $this->dayFile();
        $this->index([$name]);
        // The text of a name contains a code pattern before the real one.
        $this->file($name, ['{"product_name":"\"code\":\"'.self::BARCODE.'\"","code":"5555555555555"}']);

        $this->runCommand();

        $this->assertSame('Yogurt', OffProduct::find(self::BARCODE)->data['product_name_it']);
    }

    public function test_broken_gzip_is_not_recorded_and_the_temporary_file_is_removed(): void
    {
        $this->cache();
        $name = $this->dayFile();
        $this->index([$name]);
        $gz = gzencode(str_repeat(json_encode($this->doc('1111111111111'))."\n", 5000));
        Http::fake([self::BASE.$name => Http::response(substr($gz, 0, (int) (strlen($gz) / 2)))]);
        Log::spy();

        $this->runCommand(1);

        $this->assertSame(0, OffDeltaImport::count());
        $this->assertSame([], File::exists(storage_path('app/off-delta')) ? File::files(storage_path('app/off-delta')) : []);
        Log::shouldHaveReceived('error')->once();
    }

    public function test_a_failed_download_is_not_recorded(): void
    {
        $this->cache();
        $name = $this->dayFile();
        $this->index([$name]);
        Http::fake([self::BASE.$name => Http::response('', 503)]);

        $this->runCommand(1);

        $this->assertSame(0, OffDeltaImport::count());
    }

    public function test_an_unavailable_index_does_nothing(): void
    {
        $this->cache();
        Http::fake([self::BASE.'index.txt' => Http::response('', 500)]);

        $this->runCommand(1);

        $this->assertSame(0, OffDeltaImport::count());
    }

    /**
     * @return array{Household, User}
     */
    private function household(string $locale, string $barcode, bool $completed): array
    {
        $user = User::factory()->create();
        $user->forceFill(['locale' => $locale])->save();
        $household = Household::factory()->create();
        $household->members()->attach($user->id, ['role' => 'owner', 'joined_at' => now()]);
        Product::factory()->create([
            'household_id' => $household->id,
            'barcode' => $barcode,
            'off_completed_at' => $completed ? now() : null,
        ]);

        return [$household, $user];
    }

    public function test_queues_propagation_for_changed_codes_and_completion_for_found_ones(): void
    {
        Queue::fake();
        $this->cache();
        $this->cache('1111111111111', found: false);
        $this->cache('3333333333333');
        [$updated] = $this->household('it', self::BARCODE, true);
        [$updated2] = $this->household('en', self::BARCODE, true);
        [$pending] = $this->household('es', '1111111111111', false);
        [$unchanged] = $this->household('en', '3333333333333', true);
        $this->household('en', '1111111111111', true);
        $deleted = $this->household('en', self::BARCODE, true)[0];
        $deleted->delete();
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [
            $this->doc(self::BARCODE),
            $this->doc('1111111111111'),
            ['code' => '3333333333333', 'product_name_it' => 'Yogurt', 'brands' => 'Milbona', 'quantity' => '500 g', 'last_modified_t' => 2000],
        ]);

        $this->runCommand();

        $import = OffDeltaImport::first();
        $this->assertSame(1, $import->products_found);
        $this->assertSame(1, $import->products_updated);
        // Two households propagated and one completed (the one with the completed product is not pending).
        $this->assertSame(3, $import->households_queued);
        Queue::assertPushed(PropagateOffProducts::class, 2);
        Queue::assertPushed(PropagateOffProducts::class, fn ($job) => $job->householdId === $updated->id && $job->barcodes === [self::BARCODE]);
        Queue::assertPushed(PropagateOffProducts::class, fn ($job) => $job->householdId === $updated2->id);
        Queue::assertNotPushed(PropagateOffProducts::class, fn ($job) => $job->householdId === $deleted->id);
        Queue::assertPushed(CompleteProducts::class, 1);
        Queue::assertPushed(CompleteProducts::class, fn ($job) => $job->householdId === $pending->id && $job->round === 1 && $job->locale === 'es');
        Queue::assertNotPushed(PropagateOffProducts::class, fn ($job) => $job->householdId === $unchanged->id);
    }

    public function test_rerun_of_an_imported_file_queues_nothing(): void
    {
        Queue::fake();
        $this->cache();
        $this->household('it', self::BARCODE, true);
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [$this->doc(self::BARCODE)]);

        $this->runCommand();
        $changes = OffProductChange::count();
        $this->runCommand();

        $this->assertSame(1, OffDeltaImport::count());
        $this->assertSame($changes, OffProductChange::count());
        Queue::assertPushed(PropagateOffProducts::class, 1);
    }

    public function test_the_same_document_in_a_file_imported_again_changes_nothing(): void
    {
        $this->cache();
        $first = $this->fileName('2026-12-06 06:48:00', '2026-12-07 06:48:00');
        $second = $this->dayFile();
        $this->index([$first, $second]);
        $this->file($first, [$this->doc(self::BARCODE)]);
        $this->file($second, [$this->doc(self::BARCODE)]);

        $this->runCommand();

        $this->assertSame([1, 0], OffDeltaImport::orderBy('starts_at')->pluck('products_updated')->all());
        $this->assertSame(1, OffProductChange::where('field', 'product_name_it')->count());
    }

    public function test_gap_logs_a_warning(): void
    {
        $this->cache();
        OffDeltaImport::create(['file' => $this->fileName('2026-12-03 06:48:00', '2026-12-04 06:48:00'), 'starts_at' => '2026-12-03 06:48:00', 'ends_at' => '2026-12-04 06:48:00', 'imported_at' => '2026-12-04 08:00:00', 'products_read' => 0, 'products_updated' => 0, 'products_found' => 0, 'households_queued' => 0]);
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [$this->doc(self::BARCODE)]);
        Log::spy();

        $this->runCommand();

        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, 'gap'))->once();
        $this->assertSame(2, OffDeltaImport::count());
    }

    public function test_no_gap_warning_when_files_are_contiguous(): void
    {
        $this->cache();
        OffDeltaImport::create(['file' => $this->fileName('2026-12-06 06:48:00', '2026-12-07 06:48:00'), 'starts_at' => '2026-12-06 06:48:00', 'ends_at' => '2026-12-07 06:48:00', 'imported_at' => '2026-12-07 08:00:00', 'products_read' => 0, 'products_updated' => 0, 'products_found' => 0, 'households_queued' => 0]);
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [$this->doc(self::BARCODE)]);
        Log::spy();

        $this->runCommand();

        Log::shouldNotHaveReceived('warning');
    }

    public function test_no_file_of_the_day_at_noon_logs_a_warning(): void
    {
        Date::setTestNow('2026-12-08 12:00:00');
        $this->cache();
        $this->index([$this->fileName('2026-12-06 06:48:00', '2026-12-07 06:48:00')]);
        $this->file($this->fileName('2026-12-06 06:48:00', '2026-12-07 06:48:00'), [$this->doc(self::BARCODE)]);
        Log::spy();

        $this->runCommand();

        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, 'file of the day'))->once();
    }

    public function test_before_noon_it_does_not(): void
    {
        Date::setTestNow('2026-12-08 11:00:00');
        $this->cache();
        $this->index([$this->fileName('2026-12-06 06:48:00', '2026-12-07 06:48:00')]);
        $this->file($this->fileName('2026-12-06 06:48:00', '2026-12-07 06:48:00'), [$this->doc(self::BARCODE)]);
        Log::spy();

        $this->runCommand();

        Log::shouldNotHaveReceived('warning');
    }

    public function test_noon_with_the_file_of_the_day_does_not_warn(): void
    {
        Date::setTestNow('2026-12-08 12:00:00');
        $this->cache();
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [$this->doc(self::BARCODE)]);
        Log::spy();

        $this->runCommand();

        Log::shouldNotHaveReceived('warning');
    }

    private function breakTheQueue(): void
    {
        config([
            'queue.connections.broken' => ['driver' => 'missing-driver'],
            'queue.default' => 'broken',
        ]);
    }

    public function test_a_file_whose_households_cannot_be_queued_is_not_recorded(): void
    {
        $this->cache();
        $this->household('it', self::BARCODE, true);
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [$this->doc(self::BARCODE)]);
        $this->breakTheQueue();
        Log::spy();

        $this->runCommand(1);

        $this->assertSame(0, OffDeltaImport::count());
        Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains($message, $name))->once();
    }

    public function test_a_retry_after_a_queueing_failure_queues_the_households_again(): void
    {
        $this->cache();
        $this->cache('1111111111111', found: false);
        // Not in the file: it keeps the cutoff of the first run where it was.
        $this->cache('3333333333333');
        [$household] = $this->household('it', self::BARCODE, true);
        [$pending] = $this->household('en', '1111111111111', false);
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [$this->doc(self::BARCODE), $this->doc('1111111111111')]);
        $this->breakTheQueue();

        $this->runCommand(1);
        $this->assertSame('Yogurt greco', OffProduct::find(self::BARCODE)->data['product_name_it']);
        $this->assertTrue(OffProduct::find('1111111111111')->found);

        Queue::fake();
        // A new fake: the body of the first answer was read already.
        Http::swap(new Factory);
        $this->index([$name]);
        $this->file($name, [$this->doc(self::BARCODE), $this->doc('1111111111111')]);
        $this->runCommand();

        $import = OffDeltaImport::sole();
        $this->assertSame(0, $import->products_updated);
        $this->assertSame(2, $import->households_queued);
        Queue::assertPushed(PropagateOffProducts::class, fn ($job) => $job->householdId === $household->id && $job->barcodes === [self::BARCODE]);
        Queue::assertPushed(CompleteProducts::class, fn ($job) => $job->householdId === $pending->id);
    }

    public function test_an_older_document_is_not_queued_again(): void
    {
        Queue::fake();
        $this->cache(data: ['last_modified_t' => 3000]);
        $this->household('it', self::BARCODE, true);
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, [$this->doc(self::BARCODE)]);

        $this->runCommand();

        $this->assertSame(0, OffDeltaImport::sole()->households_queued);
        Queue::assertNothingPushed();
    }

    public function test_many_updated_codes_are_queued_in_chunks(): void
    {
        Queue::fake();
        $household = Household::factory()->create();
        $docs = [];
        foreach (range(1, 600) as $i) {
            $code = str_pad((string) $i, 13, '0', STR_PAD_LEFT);
            $this->cache($code);
            $docs[] = $this->doc($code);
        }
        Product::factory()->create(['household_id' => $household->id, 'barcode' => '0000000000001', 'off_completed_at' => now()]);
        Product::factory()->create(['household_id' => $household->id, 'barcode' => '0000000000600', 'off_completed_at' => now()]);
        $name = $this->dayFile();
        $this->index([$name]);
        $this->file($name, $docs);

        $this->runCommand();

        $this->assertSame(600, OffDeltaImport::sole()->products_updated);
        $this->assertSame(1, OffDeltaImport::sole()->households_queued);
        Queue::assertPushed(PropagateOffProducts::class, 1);
        Queue::assertPushed(PropagateOffProducts::class, fn ($job) => $job->householdId === $household->id
            && collect($job->barcodes)->sort()->values()->all() === ['0000000000001', '0000000000600']);
    }

    public function test_the_download_has_a_connect_timeout_and_the_configured_total_timeout(): void
    {
        config(['comelo.off_delta_timeout' => 1234]);
        $this->cache();
        $name = $this->dayFile();
        $this->index([$name]);
        $options = [];
        Http::fake([self::BASE.$name => function ($request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(gzencode(json_encode($this->doc(self::BARCODE))."\n"));
        }]);

        $this->runCommand();

        $this->assertSame(1234, $options['timeout']);
        $this->assertSame(30, $options['connect_timeout']);
    }

    /**
     * The scheduled event as built at the given time: the time window is read when the schedule is defined.
     */
    private function eventAt(string $time): Event
    {
        Date::setTestNow($time);
        $this->app->instance(Schedule::class, new Schedule('UTC'));
        Facade::clearResolvedInstance(Schedule::class);
        require base_path('routes/console.php');

        return collect($this->app->make(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'comelo:off-daily-updates'));
    }

    public function test_schedule_runs_hourly_from_8_to_12_utc(): void
    {
        $event = $this->eventAt('2026-12-08 08:00:00');

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertSame(0, Date::now($event->timezone)->utcOffset());
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(180, $event->expiresAt);
        $this->assertTrue($event->onOneServer);

        foreach (['2026-12-08 07:00:00' => false, '2026-12-08 08:00:00' => true, '2026-12-08 10:00:00' => true, '2026-12-08 12:00:00' => true, '2026-12-08 13:00:00' => false] as $time => $runs) {
            $this->assertSame($runs, $this->eventAt($time)->filtersPass($this->app), $time);
        }
    }
}
