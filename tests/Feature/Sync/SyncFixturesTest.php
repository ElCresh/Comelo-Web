<?php

namespace Tests\Feature\Sync;

use App\Domain\Contract\Contract;
use App\Domain\Sync\OperationApplier;
use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsContract;
use Tests\Support\FixtureState;
use Tests\TestCase;

/**
 * Replays the shared sync fixtures through POST /households/{householdId}/sync.
 */
class SyncFixturesTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function fixtures(): array
    {
        $files = glob(dirname(__DIR__, 3).'/resources/contract/api/fixtures/sync/[0-9][0-9]-*.json');
        $cases = [];

        foreach ($files as $file) {
            $cases[basename($file, '.json')] = [$file];
        }

        return $cases;
    }

    public function test_every_shared_fixture_is_present(): void
    {
        $this->assertCount(31, self::fixtures());
    }

    public function test_every_operation_type_of_the_contract_has_a_rule(): void
    {
        $mapping = $this->app->make(Contract::class)->document()['components']['schemas']['Operation']['discriminator']['mapping'];
        $types = array_keys($mapping);

        sort($types);
        $handled = OperationApplier::types();
        sort($handled);

        $this->assertCount(13, $types);
        $this->assertSame($types, $handled);
    }

    #[DataProvider('fixtures')]
    public function test_fixture(string $file): void
    {
        // Products with a barcode start the Open Food Facts completion after the response: it
        // finds nothing, so the fixtures stay deterministic and offline.
        Http::fake(['world.openfoodfacts.org/*' => Http::response('', 404)]);

        $fixture = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        // Operations are sent exactly as written: decoded as objects, "{}" stays an object.
        $raw = json_decode(file_get_contents($file), false, flags: JSON_THROW_ON_ERROR);
        $household = FixtureState::load($fixture['initial']);
        $tokens = [];

        foreach ($fixture['requests'] as $i => $request) {
            Carbon::setTestNow($request['received_at']);
            $tokens[$request['device']] ??= $this->tokenFor($household, $request['device']);
            $this->app['auth']->forgetGuards();

            $response = $this->call(
                'POST',
                "/api/v1/households/{$household->id}/sync",
                server: $this->transformHeadersToServerVars([
                    'Authorization' => 'Bearer '.$tokens[$request['device']],
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ]),
                content: json_encode(['cursor' => 0, 'operations' => $raw->requests[$i]->operations], JSON_THROW_ON_ERROR),
            );

            $response->assertOk();
            $this->assertSame($request['expected_results'], $response->json('results'), "Results of request #{$i}.");
            $this->assertMatchesContract($response, 'post', '/households/{householdId}/sync');
        }

        Carbon::setTestNow();

        $this->assertSame(
            $this->canonical(FixtureState::normalize($fixture['expected'])),
            $this->canonical(FixtureState::read($household, FixtureState::offShapeProductIds($fixture['expected']))),
        );
    }

    /**
     * Device A is the owner; every other device label is another member.
     */
    private function tokenFor(Household $household, string $device): string
    {
        if ($device === 'A') {
            $user = $household->members()->wherePivot('role', 'owner')->firstOrFail();
        } else {
            $user = User::factory()->create();
            $household->members()->attach($user->id, ['role' => 'member', 'joined_at' => now()]);
        }

        return $user->createToken("device {$device}")->plainTextToken;
    }

    /**
     * Sorts the keys of every object, so that only names and values are compared.
     */
    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map($this->canonical(...), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
