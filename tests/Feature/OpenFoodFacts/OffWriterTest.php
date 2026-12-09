<?php

namespace Tests\Feature\OpenFoodFacts;

use App\Domain\OpenFoodFacts\OffWriter;
use App\Domain\OpenFoodFacts\OffWriteResult;
use App\Domain\OpenFoodFacts\WriteOutcome;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OffWriterTest extends TestCase
{
    private const URL = 'https://off.test/api/v3/product/3017620422003';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'comelo.off_write' => [
                'user' => 'comelo-bot',
                'password' => 'S3cret-pw',
                'url' => 'https://off.test',
                'basic_auth' => null,
            ],
            'comelo.version' => '0.1.0',
        ]);
    }

    /**
     * Replaces any earlier fake: the first matching one would win otherwise.
     */
    private function fake(mixed $response): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([self::URL => $response]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function write(array $values = []): OffWriteResult
    {
        return app(OffWriter::class)->write('3017620422003', $values + [
            'name' => 'Yogurt greco',
            'lang' => 'it',
            'brand' => 'Fage',
            'quantity' => '170 g',
        ]);
    }

    public function test_patches_the_reviewed_fields_as_json(): void
    {
        $this->fake(Http::response(['status' => 'success']));

        $this->write();

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->method() === 'PATCH'
                && $request->isJson()
                && $request->url() === self::URL
                && $request->hasHeader('User-Agent', (string) config('comelo.off_user_agent'))
                && $body['user_id'] === 'comelo-bot'
                && $body['password'] === 'S3cret-pw'
                && $body['comment'] === 'Comelo 0.1.0, reviewed by the instance administrator'
                && $body['lc'] === 'it'
                && $body['tags_lc'] === 'it'
                && $body['fields'] === 'none'
                && $body['product']['lang'] === 'it'
                && $body['product']['product_name_it'] === 'Yogurt greco'
                && $body['product']['quantity'] === '170 g'
                && $body['product']['brands_tags_add'] === ['Fage'];
        });
    }

    public function test_leaves_out_empty_brand_and_quantity(): void
    {
        $this->fake(Http::response(['status' => 'success']));

        $this->write(['brand' => null, 'quantity' => '']);

        Http::assertSent(function (Request $request): bool {
            $product = $request->data()['product'];

            return ! array_key_exists('brands_tags_add', $product) && ! array_key_exists('quantity', $product);
        });
    }

    public function test_uses_basic_auth_only_when_configured(): void
    {
        $this->fake(Http::response(['status' => 'success']));

        $this->write();
        Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('Authorization'));

        config(['comelo.off_write.basic_auth' => 'off:off']);
        $this->write();
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('off:off')));
    }

    public function test_success_and_warnings_are_saved(): void
    {
        $this->fake(Http::sequence()
            ->push(['status' => 'success'])
            ->push(['status' => 'success_with_warnings', 'warnings' => [['message' => ['id' => 'x'], 'field' => ['id' => 'lang']]]]));

        foreach ([1, 2] as $_) {
            $result = $this->write();

            $this->assertSame(WriteOutcome::Saved, $result->outcome);
            $this->assertNull($result->message);
        }
    }

    public function test_success_with_errors_is_saved_with_the_errors_as_message(): void
    {
        $this->fake(Http::response([
            'status' => 'success_with_errors',
            'errors' => [['message' => ['id' => 'invalid_field', 'name' => 'Field ignored'], 'field' => ['id' => 'quantity']]],
        ]));

        $result = $this->write();

        $this->assertSame(WriteOutcome::Saved, $result->outcome);
        $this->assertStringContainsString('Field ignored', (string) $result->message);
    }

    public function test_429_and_500_and_connection_errors_are_temporary(): void
    {
        foreach ([429, 500, 503] as $status) {
            $this->fake(Http::response('busy', $status));
            $this->assertSame(WriteOutcome::Temporary, $this->write()->outcome, (string) $status);
        }

        $this->fake(fn () => throw new ConnectionException('timed out'));
        $this->assertSame(WriteOutcome::Temporary, $this->write()->outcome);
    }

    public function test_403_and_failure_status_are_rejected_with_the_message(): void
    {
        $this->fake(Http::response('forbidden', 403));
        $result = $this->write();
        $this->assertSame(WriteOutcome::Rejected, $result->outcome);
        $this->assertSame('Open Food Facts answered 403', $result->message);

        $this->fake(Http::response([
            'status' => 'failure',
            'errors' => [['message' => ['id' => 'invalid_user_id', 'name' => 'Wrong user or password']]],
        ], 200));
        $result = $this->write();
        $this->assertSame(WriteOutcome::Rejected, $result->outcome);
        $this->assertStringContainsString('Wrong user or password', (string) $result->message);

        $this->fake(Http::response(['hello' => 'world']));
        $this->assertSame(WriteOutcome::Rejected, $this->write()->outcome);

        $this->fake(Http::response('<html>oops</html>'));
        $this->assertSame(WriteOutcome::Rejected, $this->write()->outcome);
    }

    public function test_a_redirect_is_rejected_not_followed(): void
    {
        $this->fake(Http::response('', 301, ['Location' => 'https://world.off.test/api/v3/product/3017620422003']));

        $result = $this->write();

        $this->assertSame(WriteOutcome::Rejected, $result->outcome);
        $this->assertSame('Open Food Facts answered 301', $result->message);
        Http::assertSentCount(1);
    }

    public function test_the_password_never_appears_in_the_message(): void
    {
        $this->fake(Http::response([
            'status' => 'failure',
            'errors' => [['message' => ['name' => 'Bad login S3cret-pw for comelo-bot']]],
        ], 200));

        $result = $this->write();

        $this->assertStringNotContainsString('S3cret-pw', (string) $result->message);
        $this->assertStringContainsString('***', (string) $result->message);

        $this->fake(Http::response(['errors' => [['message' => ['name' => str_repeat('x', 900)]]]], 400));
        $this->assertLessThanOrEqual(500, mb_strlen((string) $this->write()->message));
    }
}
