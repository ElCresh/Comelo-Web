<?php

namespace Tests\Feature\Api;

use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class HouseholdsTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    public function test_list_and_create(): void
    {
        $user = Sanctum::actingAs(User::factory()->create());

        $response = $this->postJson('/api/v1/households', ['name' => 'Holiday house']);

        $response->assertCreated()->assertJsonPath('name', 'Holiday house')
            ->assertJsonPath('role', 'owner')->assertJsonPath('member_count', 1)
            ->assertJsonPath('notifications_muted', false);
        $this->assertMatchesContract($response, 'post', '/households');

        $household = Household::findOrFail($response->json('id'));
        $this->assertSame(['fridge', 'freezer', 'pantry'], $household->places()->orderBy('position')->pluck('type')->all());

        $other = Household::factory()->create(['name' => 'Aunt']);
        $other->members()->attach($user->id, ['role' => 'member', 'joined_at' => now()]);
        $other->members()->attach(User::factory()->create()->id, ['role' => 'owner', 'joined_at' => now()]);
        Household::factory()->withOwner(User::factory()->create())->create(); // not mine

        $list = $this->getJson('/api/v1/households');
        $list->assertOk()->assertJsonCount(2);
        $this->assertMatchesContract($list, 'get', '/households');
        $this->assertSame(['Aunt' => 2, 'Holiday house' => 1], $list->collect()->pluck('member_count', 'name')->all());

        $show = $this->getJson('/api/v1/households/'.$other->id);
        $show->assertOk()->assertJsonPath('role', 'member')->assertJsonPath('member_count', 2);
        $this->assertMatchesContract($show, 'get', '/households/{householdId}');
    }

    public function test_create_validates_the_name(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->postJson('/api/v1/households', ['name' => '']);

        $response->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->assertMatchesContract($response, 'post', '/households');
    }

    public function test_only_owner_renames_and_deletes(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = Household::factory()->withOwner($owner)->create(['name' => 'Home']);
        $household->members()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);

        Sanctum::actingAs($member);
        $denied = $this->patchJson('/api/v1/households/'.$household->id, ['name' => 'Mine']);
        $denied->assertForbidden()->assertJsonPath('error', 'forbidden');
        $this->assertMatchesContract($denied, 'patch', '/households/{householdId}');
        $this->deleteJson('/api/v1/households/'.$household->id)->assertForbidden();
        $this->assertSame('Home', $household->fresh()->name);

        Sanctum::actingAs($owner);
        $renamed = $this->patchJson('/api/v1/households/'.$household->id, ['name' => 'Our flat']);
        $renamed->assertOk()->assertJsonPath('name', 'Our flat')->assertJsonPath('role', 'owner');
        $this->assertMatchesContract($renamed, 'patch', '/households/{householdId}');

        $invalid = $this->patchJson('/api/v1/households/'.$household->id, ['name' => str_repeat('x', 101)]);
        $invalid->assertStatus(422);
        $this->assertMatchesContract($invalid, 'patch', '/households/{householdId}');

        $deleted = $this->deleteJson('/api/v1/households/'.$household->id);
        $deleted->assertNoContent();
        $this->assertMatchesContract($deleted, 'delete', '/households/{householdId}');
        $this->assertSoftDeleted($household);
    }

    public function test_membership_mute_changes_only_own_row(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = Household::factory()->withOwner($owner)->create();
        $household->members()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);

        Sanctum::actingAs($member);
        $response = $this->patchJson("/api/v1/households/{$household->id}/membership", ['notifications_muted' => true]);

        $response->assertOk()->assertJsonPath('notifications_muted', true)->assertJsonPath('role', 'member');
        $this->assertMatchesContract($response, 'patch', '/households/{householdId}/membership');
        $this->assertTrue((bool) $household->members()->whereKey($member->id)->first()->pivot->notifications_muted);
        $this->assertFalse((bool) $household->members()->whereKey($owner->id)->first()->pivot->notifications_muted);

        $invalid = $this->patchJson("/api/v1/households/{$household->id}/membership", ['notifications_muted' => 'yes']);
        $invalid->assertStatus(422);
        $this->assertMatchesContract($invalid, 'patch', '/households/{householdId}/membership');
    }
}
