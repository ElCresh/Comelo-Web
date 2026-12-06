<?php

namespace Tests\Feature\Api;

use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

/**
 * Every /households/{householdId}/... operation of the contract answers 404 to people who
 * are not (or are no longer) members, and for deleted households. Operations whose routes
 * do not exist yet are skipped and start running as soon as the route is registered.
 */
class NonMemberTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    private const ID = '00000000-0000-4000-8000-0000000000aa';

    /**
     * @return array<string, array{string, string}>
     */
    public static function householdOperations(): array
    {
        $document = Yaml::parseFile(__DIR__.'/../../../resources/contract/api/openapi.yaml');
        $operations = [];

        foreach ($document['paths'] as $path => $item) {
            if (! str_starts_with($path, '/households/{householdId}')) {
                continue;
            }

            foreach (array_keys($item) as $method) {
                if (in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    $operations["$method $path"] = [$method, $path];
                }
            }
        }

        return $operations;
    }

    private function send(string $method, string $path, Household $household): TestResponse
    {
        $uri = str_replace(
            ['{householdId}', '{userId}', '{invitationId}'],
            [$household->id, '1', self::ID],
            $path,
        );

        $normalize = fn (string $value) => preg_replace('/\{\w+\??\}/', '{}', $value);
        $exists = collect(Route::getRoutes()->getRoutes())->contains(
            fn ($route) => in_array(strtoupper($method), $route->methods(), true)
                && $normalize($route->uri()) === $normalize('api/v1'.$path),
        );

        if (! $exists) {
            $this->markTestSkipped('implemented in a later task');
        }

        return $this->json($method, '/api/v1'.$uri, $method === 'get' || $method === 'delete' ? [] : $this->bodyFor($path));
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyFor(string $path): array
    {
        return match (true) {
            str_ends_with($path, '/membership') => ['notifications_muted' => true],
            str_ends_with($path, '/owner') => ['user_id' => 1],
            str_ends_with($path, '/sync') => ['cursor' => 0, 'operations' => []],
            str_ends_with($path, '/invitations') => [],
            default => ['name' => 'Renamed'],
        };
    }

    #[DataProvider('householdOperations')]
    public function test_non_member_gets_404_on_every_household_route(string $method, string $path): void
    {
        $household = Household::factory()->withOwner(User::factory()->create())->create();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->send($method, $path, $household);

        $response->assertNotFound()->assertJsonPath('error', 'not_found');
        $this->assertMatchesContract($response, $method, $path);
    }

    #[DataProvider('householdOperations')]
    public function test_deleted_household_is_404_for_members(string $method, string $path): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = Household::factory()->withOwner($owner)->create();
        $household->members()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);

        Sanctum::actingAs($owner);
        $this->deleteJson('/api/v1/households/'.$household->id)->assertNoContent();

        foreach ([$member, $owner] as $user) {
            Sanctum::actingAs($user);
            $response = $this->send($method, $path, $household);
            $response->assertNotFound()->assertJsonPath('error', 'not_found');
        }
    }

    #[DataProvider('householdOperations')]
    public function test_removed_member_gets_404_on_every_household_route(string $method, string $path): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = Household::factory()->withOwner($owner)->create();
        $household->members()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/households/{$household->id}/members/{$member->id}")->assertNoContent();

        Sanctum::actingAs($member);
        $this->send($method, $path, $household)->assertNotFound()->assertJsonPath('error', 'not_found');
    }

    public function test_malformed_household_id_is_404(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/households/not-a-uuid')->assertNotFound()->assertJsonPath('error', 'not_found');
        $this->getJson('/api/v1/households/12345')->assertNotFound();
    }
}
