<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\OffWriter;
use App\Domain\OpenFoodFacts\SendOffContribution;
use App\Models\OffContribution;
use App\Models\OffProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SendOffContributionTest extends TestCase
{
    use RefreshDatabase;

    private const BARCODE = '3017620422003';

    private const STAGING = 'https://off.test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'comelo.off_write' => [
                'user' => 'comelo-bot',
                'password' => 'S3cret-pw',
                'url' => self::STAGING,
                'basic_auth' => null,
            ],
            'comelo.version' => '0.1.0',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function contribution(array $attributes = []): OffContribution
    {
        OffProduct::create(['barcode' => self::BARCODE, 'found' => false, 'data' => null, 'fetched_at' => now()->subDay()]);

        return OffContribution::create($attributes + [
            'barcode' => self::BARCODE,
            'status' => OffContribution::QUEUED,
            'decided_at' => now(),
            'sent_values' => ['name' => 'Yogurt greco', 'lang' => 'it', 'brand' => 'Fage', 'quantity' => '170 g'],
        ]);
    }

    /**
     * Fakes the read of the product (GET) and the write (PATCH) separately.
     */
    private function fakeOff(mixed $read, mixed $write = null): void
    {
        Http::fake(function (Request $request) use ($read, $write) {
            if ($request->method() === 'PATCH') {
                return $write ?? Http::response(['status' => 'success']);
            }

            return $read;
        });
    }

    private function notOnOff(): mixed
    {
        return Http::response(['status' => 0], 404);
    }

    private function onOff(): mixed
    {
        return Http::response(['status' => 1, 'product' => ['product_name' => 'Yogurt greco', 'brands' => 'Fage']]);
    }

    private function job(int $attempts = 1): SendOffContribution
    {
        $job = (new SendOffContribution(self::BARCODE))->withFakeQueueInteractions();
        $job->job->attempts = $attempts;

        return $job;
    }

    private function handle(SendOffContribution $job): SendOffContribution
    {
        app()->call([$job, 'handle']);

        return $job;
    }

    private function writes(): int
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'PATCH')->count();
    }

    private function reads(): int
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'GET')->count();
    }

    public function test_a_code_still_unknown_is_written_and_marked_sent(): void
    {
        $this->contribution();
        $this->fakeOff($this->notOnOff());

        $this->handle($this->job())->assertNotReleased();

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::SENT, $contribution->status);
        $this->assertNotNull($contribution->sent_at);
        $this->assertNotNull($contribution->write_attempted_at);
        $this->assertNull($contribution->error);
        $this->assertSame(1, $this->writes());
        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && $request->url() === self::STAGING.'/api/v3/product/'.self::BARCODE
            && $request['product']['product_name_it'] === 'Yogurt greco');
    }

    public function test_a_code_now_on_off_is_not_written_and_marked_already_on_off(): void
    {
        $this->contribution();
        $this->fakeOff($this->onOff());

        $this->handle($this->job());

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::ALREADY_ON_OFF, $contribution->status);
        $this->assertNull($contribution->write_attempted_at);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/api/v3/product/'));
    }

    public function test_a_code_already_found_in_the_cache_is_not_written(): void
    {
        $this->contribution();
        OffProduct::whereKey(self::BARCODE)->update(['found' => true]);
        $this->fakeOff(Http::response('', 503));

        $this->handle($this->job());

        $this->assertSame(OffContribution::ALREADY_ON_OFF, OffContribution::find(self::BARCODE)->status);
        $this->assertSame(0, $this->writes());
    }

    public function test_a_code_found_after_a_lost_answer_counts_as_sent(): void
    {
        $this->contribution(['write_attempted_at' => now()->subHour()]);
        $this->fakeOff($this->onOff());

        $this->handle($this->job());

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::SENT, $contribution->status);
        $this->assertNotNull($contribution->sent_at);
        $this->assertSame(0, $this->writes());
    }

    public function test_a_rejection_fails_at_once_with_the_message(): void
    {
        $this->contribution();
        $this->fakeOff($this->notOnOff(), Http::response([
            'status' => 'failure',
            'errors' => [['message' => ['id' => 'invalid_code', 'name' => 'Invalid code']]],
        ], 400));

        $this->handle($this->job())->assertNotReleased();

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::FAILED, $contribution->status);
        $this->assertSame('Invalid code', $contribution->error);
        $this->assertNull($contribution->sent_at);
    }

    public function test_a_temporary_error_releases_the_job(): void
    {
        $this->contribution();
        $this->fakeOff($this->notOnOff(), Http::response('', 503));

        $this->handle($this->job(2))->assertReleased(300);

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::QUEUED, $contribution->status);
        $this->assertNotNull($contribution->write_attempted_at);
    }

    public function test_a_temporary_error_on_the_last_attempt_fails_with_the_message(): void
    {
        $this->contribution();
        $this->fakeOff($this->notOnOff(), Http::response('', 503));

        $this->handle($this->job(5))->assertNotReleased();

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::FAILED, $contribution->status);
        $this->assertSame('Open Food Facts answered 503', $contribution->error);
    }

    public function test_a_temporary_error_with_the_sync_queue_fails_with_the_message(): void
    {
        config(['queue.default' => 'sync']);
        $this->contribution();
        $this->fakeOff($this->notOnOff(), Http::response('', 503));

        SendOffContribution::dispatch(self::BARCODE);

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::FAILED, $contribution->status);
        $this->assertSame('Open Food Facts answered 503', $contribution->error);
        $this->assertNotNull($contribution->write_attempted_at);
    }

    public function test_off_unavailable_with_the_sync_queue_fails_with_the_message(): void
    {
        config(['queue.default' => 'sync']);
        $this->contribution();
        $this->fakeOff(Http::response('', 503));

        SendOffContribution::dispatch(self::BARCODE);

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::FAILED, $contribution->status);
        $this->assertSame('Open Food Facts could not be reached.', $contribution->error);
        $this->assertSame(0, $this->writes());
    }

    public function test_off_unavailable_before_writing_releases_the_job(): void
    {
        $this->contribution();
        $this->fakeOff(Http::response('', 503));

        $this->handle($this->job())->assertReleased(60);

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::QUEUED, $contribution->status);
        $this->assertNull($contribution->write_attempted_at);
        $this->assertSame(0, $this->writes());
    }

    public function test_ignored_fields_are_kept_as_the_message_of_a_sent_product(): void
    {
        $this->contribution();
        $this->fakeOff($this->notOnOff(), Http::response([
            'status' => 'success_with_errors',
            'errors' => [['message' => ['name' => 'Invalid quantity'], 'field' => ['id' => 'quantity']]],
        ]));

        $this->handle($this->job());

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::SENT, $contribution->status);
        $this->assertSame('Invalid quantity (quantity)', $contribution->error);
    }

    public function test_without_credentials_it_fails_without_calling_off(): void
    {
        config(['comelo.off_write.password' => null]);
        $this->contribution();
        Http::fake();

        $this->handle($this->job());

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::FAILED, $contribution->status);
        $this->assertSame('Open Food Facts credentials missing', $contribution->error);
        Http::assertNothingSent();
    }

    public function test_a_contribution_no_longer_queued_is_left_alone(): void
    {
        $this->contribution(['status' => OffContribution::DISCARDED]);
        Http::fake();

        $this->handle($this->job());

        $this->assertSame(OffContribution::DISCARDED, OffContribution::find(self::BARCODE)->status);
        Http::assertNothingSent();
    }

    public function test_after_sending_to_staging_the_cache_is_not_reloaded(): void
    {
        $this->contribution();
        $this->fakeOff($this->notOnOff());

        $this->handle($this->job());

        $this->assertSame(OffContribution::SENT, OffContribution::find(self::BARCODE)->status);
        $this->assertSame(1, $this->reads());
    }

    public function test_after_sending_to_open_food_facts_the_cache_is_reloaded(): void
    {
        config(['comelo.off_write.url' => 'https://world.openfoodfacts.org/']);
        $this->contribution();
        $reads = 0;
        Http::fake(function (Request $request) use (&$reads) {
            if ($request->method() === 'PATCH') {
                return Http::response(['status' => 'success']);
            }

            return ++$reads === 1 ? $this->notOnOff() : $this->onOff();
        });

        $this->handle($this->job());

        $this->assertSame(OffContribution::SENT, OffContribution::find(self::BARCODE)->status);
        $this->assertSame(2, $this->reads());
        $this->assertTrue(OffProduct::find(self::BARCODE)->found);
    }

    public function test_an_unexpected_error_while_writing_does_not_leak_its_text(): void
    {
        $this->contribution();
        $this->fakeOff($this->notOnOff());
        $this->mock(OffWriter::class)->shouldReceive('write')
            ->andThrow(new RuntimeException('cURL error for https://off.test with S3cret-pw'));

        try {
            $this->handle($this->job());
            $this->fail('The job should have thrown.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('S3cret-pw', $e->getMessage());
            $this->assertStringNotContainsString('off.test', $e->getMessage());
            $this->assertNull($e->getPrevious());
        }

        (new SendOffContribution(self::BARCODE))->failed($e);

        $contribution = OffContribution::find(self::BARCODE);
        $this->assertSame(OffContribution::FAILED, $contribution->status);
        $this->assertStringNotContainsString('S3cret-pw', (string) $contribution->error);
    }

    public function test_the_retry_policy(): void
    {
        $job = new SendOffContribution(self::BARCODE);

        $this->assertSame(5, $job->tries);
        $this->assertSame([60, 300, 900, 3600], $job->backoff());
    }
}
