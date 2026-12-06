<?php

namespace Tests\Feature\Api;

use App\Domain\Households\RemoveMember;
use App\Domain\Households\TransferOwnership;
use App\Models\Household;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class MembersTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    private function household(User $owner): Household
    {
        return Household::factory()->withOwner($owner)->create();
    }

    private function join(Household $household, User $user, string $joinedAt, string $role = 'member'): void
    {
        $household->members()->attach($user->id, ['role' => $role, 'joined_at' => $joinedAt]);
    }

    private function roleOf(Household $household, User $user): ?string
    {
        return $household->members()->whereKey($user->id)->first()?->pivot->role;
    }

    public function test_any_member_lists_members(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member, now()->addDay()->toDateTimeString());

        Sanctum::actingAs($member);
        $response = $this->getJson("/api/v1/households/{$household->id}/members");

        $response->assertOk()->assertJsonCount(2)->assertJsonPath('0.user_id', $owner->id)->assertJsonPath('1.role', 'member');
        $this->assertMatchesContract($response, 'get', '/households/{householdId}/members');
    }

    public function test_owner_leaving_passes_role_to_oldest_member(): void
    {
        $owner = User::factory()->create();
        $young = User::factory()->create();
        $oldB = User::factory()->create();
        $oldA = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $young, '2026-03-01 10:00:00');
        $this->join($household, $oldB, '2026-01-01 10:00:00');
        $this->join($household, $oldA, '2026-01-01 10:00:00');
        [$first, $second] = $oldA->id < $oldB->id ? [$oldA, $oldB] : [$oldB, $oldA];

        Sanctum::actingAs($owner);
        $response = $this->deleteJson("/api/v1/households/{$household->id}/members/{$owner->id}");

        $response->assertNoContent();
        $this->assertMatchesContract($response, 'delete', '/households/{householdId}/members/{userId}');
        $this->assertNull($this->roleOf($household, $owner));
        $this->assertSame('owner', $this->roleOf($household, $first));
        $this->assertSame('member', $this->roleOf($household, $second));
        $this->assertSame('member', $this->roleOf($household, $young));
        $this->assertNotSoftDeleted($household);

        $this->getJson('/api/v1/households/'.$household->id)->assertNotFound();
    }

    public function test_last_member_cannot_leave(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);

        Sanctum::actingAs($owner);
        $response = $this->deleteJson("/api/v1/households/{$household->id}/members/{$owner->id}");

        $response->assertStatus(409)->assertJsonPath('error', 'last_member');
        $this->assertMatchesContract($response, 'delete', '/households/{householdId}/members/{userId}');
        $this->assertNotSoftDeleted($household);
        $this->assertSame('owner', $this->roleOf($household, $owner));
    }

    public function test_member_leaves_and_loses_access(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member, now()->toDateTimeString());

        Sanctum::actingAs($member);
        $this->deleteJson("/api/v1/households/{$household->id}/members/{$member->id}")->assertNoContent();

        $this->assertSame('owner', $this->roleOf($household, $owner));
        $this->getJson("/api/v1/households/{$household->id}/members")->assertNotFound();
    }

    public function test_member_cannot_remove_others(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member, now()->toDateTimeString());

        Sanctum::actingAs($member);
        $response = $this->deleteJson("/api/v1/households/{$household->id}/members/{$owner->id}");

        $response->assertForbidden();
        $this->assertMatchesContract($response, 'delete', '/households/{householdId}/members/{userId}');
        $this->assertSame('owner', $this->roleOf($household, $owner));
    }

    public function test_owner_removes_a_member_and_unknown_member_is_404(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $stranger = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member, now()->toDateTimeString());

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/households/{$household->id}/members/{$stranger->id}")->assertNotFound();
        $this->deleteJson("/api/v1/households/{$household->id}/members/abc")->assertNotFound();
        $this->deleteJson("/api/v1/households/{$household->id}/members/{$member->id}")->assertNoContent();

        $this->assertNull($this->roleOf($household, $member));
        $this->assertSame('owner', $this->roleOf($household, $owner));
    }

    public function test_transfer_ownership(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $stranger = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member, now()->toDateTimeString());

        Sanctum::actingAs($owner);
        $bad = $this->postJson("/api/v1/households/{$household->id}/owner", ['user_id' => $stranger->id]);
        $bad->assertStatus(422)->assertJsonValidationErrors(['user_id']);
        $this->assertMatchesContract($bad, 'post', '/households/{householdId}/owner');

        $response = $this->postJson("/api/v1/households/{$household->id}/owner", ['user_id' => $member->id]);

        $response->assertOk()->assertJsonPath('role', 'member');
        $this->assertMatchesContract($response, 'post', '/households/{householdId}/owner');
        $this->assertSame('member', $this->roleOf($household, $owner));
        $this->assertSame('owner', $this->roleOf($household, $member));

        $denied = $this->postJson("/api/v1/households/{$household->id}/owner", ['user_id' => $owner->id]);
        $denied->assertForbidden();
        $this->assertMatchesContract($denied, 'post', '/households/{householdId}/owner');
    }

    public function test_transfer_to_a_user_id_beyond_64_bits_is_422(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);
        Sanctum::actingAs($owner);

        $response = $this->call('POST', "/api/v1/households/{$household->id}/owner", [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '{"user_id": 100000000000000000000}');

        $response->assertStatus(422)->assertJsonValidationErrors(['user_id' => 'must be an integer']);
        $this->assertMatchesContract($response, 'post', '/households/{householdId}/owner');
        $this->assertSame('owner', $this->roleOf($household, $owner));
    }

    public function test_transfer_to_a_member_who_left_keeps_exactly_one_owner(): void
    {
        $owner = User::factory()->create();
        $gone = User::factory()->create();
        $household = $this->household($owner);

        try {
            app(TransferOwnership::class)($household, $owner->id, $gone->id);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('user_id', $e->errors());
        }

        $this->assertSame('owner', $this->roleOf($household, $owner));
        $this->assertSame(1, $household->members()->wherePivot('role', 'owner')->count());
    }

    public function test_transfer_by_someone_who_is_no_longer_owner_keeps_exactly_one_owner(): void
    {
        $oldOwner = User::factory()->create();
        $successor = User::factory()->create();
        $other = User::factory()->create();
        $household = $this->household($oldOwner);
        $this->join($household, $successor, now()->toDateTimeString());
        $this->join($household, $other, now()->addDay()->toDateTimeString());

        app(RemoveMember::class)($household, $oldOwner);

        $this->expectException(ModelNotFoundException::class);

        try {
            app(TransferOwnership::class)($household, $oldOwner->id, $other->id);
        } finally {
            $this->assertSame(1, $household->members()->wherePivot('role', 'owner')->count());
            $this->assertSame('owner', $this->roleOf($household, $successor));
        }
    }

    public function test_huge_user_id_in_the_path_is_404(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/households/{$household->id}/members/99999999999999999999")->assertNotFound();
        $this->deleteJson("/api/v1/households/{$household->id}/members/9999999999999999999")->assertNotFound();
    }

    public function test_household_binding_without_a_user_is_not_found(): void
    {
        $bind = Route::getBindingCallback('householdId');

        $this->expectException(ModelNotFoundException::class);

        $bind('00000000-0000-4000-8000-0000000000aa');
    }
}
