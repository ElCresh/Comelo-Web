<?php

namespace Tests\Feature\Pantry;

use App\Domain\Pantry\ActiveHousehold;
use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActiveHouseholdTest extends TestCase
{
    use RefreshDatabase;

    private function join(User $user, Household $household, string $joinedAt): void
    {
        $household->members()->attach($user->id, ['role' => 'member', 'joined_at' => $joinedAt]);
    }

    public function test_remembered_household_is_used(): void
    {
        $user = User::factory()->create();
        $first = Household::factory()->create();
        $second = Household::factory()->create();
        $this->join($user, $first, '2026-01-01 10:00:00');
        $this->join($user, $second, '2026-02-01 10:00:00');

        $active = app(ActiveHousehold::class);
        $active->remember($user, $second);

        $this->assertSame($second->id, $user->fresh()->web_household_id);
        $this->assertSame($second->id, $active->for($user->fresh())?->id);
    }

    public function test_falls_back_to_first_joined_household(): void
    {
        $user = User::factory()->create();
        $later = Household::factory()->create();
        $earlier = Household::factory()->create();
        $this->join($user, $later, '2026-03-01 10:00:00');
        $this->join($user, $earlier, '2026-01-01 10:00:00');

        $this->assertNull($user->web_household_id);
        $this->assertSame($earlier->id, app(ActiveHousehold::class)->for($user)?->id);
    }

    public function test_forgets_a_household_the_user_left_or_deleted(): void
    {
        $user = User::factory()->create();
        $first = Household::factory()->create();
        $left = Household::factory()->create();
        $deleted = Household::factory()->create();
        $this->join($user, $first, '2026-01-01 10:00:00');
        $this->join($user, $left, '2026-02-01 10:00:00');
        $this->join($user, $deleted, '2026-03-01 10:00:00');
        $active = app(ActiveHousehold::class);

        $active->remember($user, $left);
        $left->members()->detach($user->id);
        $this->assertSame($first->id, $active->for($user->fresh())?->id);
        $this->assertNull($user->fresh()->web_household_id);

        $active->remember($user, $deleted);
        $deleted->delete();
        $this->assertSame($first->id, $active->for($user->fresh())?->id);
        $this->assertNull($user->fresh()->web_household_id);
    }

    public function test_null_when_user_has_no_household(): void
    {
        $user = User::factory()->create();
        $other = Household::factory()->create();
        $user->forceFill(['web_household_id' => $other->id])->save();

        $this->assertNull(app(ActiveHousehold::class)->for($user));
    }

    public function test_hard_deleted_household_clears_the_column(): void
    {
        $user = User::factory()->create();
        $household = Household::factory()->withOwner($user)->create();
        app(ActiveHousehold::class)->remember($user, $household);

        $household->forceDelete();

        $this->assertNull($user->fresh()->web_household_id);
    }
}
