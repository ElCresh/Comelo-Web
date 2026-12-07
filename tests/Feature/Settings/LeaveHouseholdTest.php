<?php

namespace Tests\Feature\Settings;

use App\Models\Household;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class LeaveHouseholdTest extends TestCase
{
    use RefreshDatabase;

    private function household(User $owner, string $name, string $place): Household
    {
        $household = Household::factory()->withOwner($owner)->state(['name' => $name])->create();
        Place::factory()->create(['household_id' => $household->id, 'name' => $place, 'type' => 'pantry', 'position' => 0]);

        return $household;
    }

    private function join(Household $household, User $user, string $joinedAt): void
    {
        $household->members()->attach($user->id, ['role' => 'member', 'joined_at' => $joinedAt]);
    }

    private function page(Household $household)
    {
        return Livewire::test('pages::settings.household', ['household' => $household->id]);
    }

    public function test_the_owner_leaves_and_the_confirmation_names_the_next_owner(): void
    {
        $owner = User::factory()->create();
        $early = User::factory()->create(['name' => 'Early Bird']);
        $late = User::factory()->create(['name' => 'Late Owl']);
        $household = $this->household($owner, 'Casa', 'Cantina');
        $this->join($household, $late, now()->addMinute()->toDateTimeString());
        $this->join($household, $early, now()->subMinute()->toDateTimeString());

        $this->actingAs($owner);

        $this->page($household)
            ->assertSee('Early Bird becomes the owner.')
            ->assertDontSee('Late Owl becomes the owner.')
            ->call('leave')
            ->assertRedirect(route('settings.households'));

        $this->assertSame('owner', DB::table('household_members')->where('household_id', $household->id)->where('user_id', $early->id)->value('role'));
    }

    public function test_a_plain_member_is_not_told_about_the_owner_change(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner, 'Casa', 'Cantina');
        $this->join($household, $member, now()->toDateTimeString());

        $this->actingAs($member);

        $this->page($household)->assertDontSee('becomes the owner.');
    }

    public function test_the_last_member_sees_leave_disabled_and_a_pointer_to_delete(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner, 'Casa', 'Cantina');

        $this->actingAs($owner);

        $html = $this->page($household)->html();

        $this->assertMatchesRegularExpression('/<button[^>]*data-test="leave-household"[^>]*>/', $html);
        preg_match('/<button[^>]*data-test="leave-household"[^>]*>/', $html, $button);
        $this->assertStringContainsString('disabled', $button[0]);
        $this->assertStringContainsString('aria-describedby="leave-household-hint"', $button[0]);
        $this->assertStringContainsString('id="leave-household-hint"', $html);
        $this->assertStringContainsString('Delete the household', $html);
        // The sheet that confirms leaving is not offered to the last member.
        $this->assertStringNotContainsString('data-test="confirm-leave-household"', $html);
    }

    public function test_calling_leave_anyway_shows_the_last_member_message_and_changes_nothing(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner, 'Casa', 'Cantina');

        $this->actingAs($owner);

        $this->page($household)
            ->call('leave')
            ->assertSee('You are the last member of this household: delete it instead of leaving.')
            ->assertNoRedirect();

        $this->assertTrue($household->members()->whereKey($owner->id)->exists());
        $this->assertNotSoftDeleted($household);
    }

    public function test_after_leaving_the_active_household_the_root_shows_the_next_one(): void
    {
        $owner = User::factory()->create();
        $person = User::factory()->create();
        $shared = $this->household($owner, 'Shared', 'Shared shelf');
        $own = $this->household($person, 'Own', 'Own shelf');
        $this->join($shared, $person, now()->subDay()->toDateTimeString());
        DB::table('household_members')->where('household_id', $own->id)->update(['joined_at' => now()->subHour()]);
        $person->forceFill(['web_household_id' => $shared->id])->save();

        $this->actingAs($person);

        $this->get('/')->assertSee('Shared shelf');

        $this->page($shared)->call('leave');

        $this->get('/')->assertOk()->assertSee('Own shelf')->assertDontSee('Shared shelf');
        $this->assertSame($own->id, $person->fresh()->web_household_id);
    }

    public function test_after_deleting_the_only_household_the_root_shows_the_empty_page(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner, 'Casa', 'Cantina');
        $owner->forceFill(['web_household_id' => $household->id])->save();

        $this->actingAs($owner);

        $this->page($household)->call('deleteHousehold');

        $this->get('/')->assertOk()
            ->assertSee('You are not in a household yet')
            ->assertDontSee('Cantina');
    }

    public function test_removing_yourself_through_the_remove_action_is_refused(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner, 'Casa', 'Cantina');
        $this->join($household, $member, now()->toDateTimeString());

        $this->actingAs($owner);

        $this->page($household)
            ->call('removeMember', $owner->id)
            ->assertOk()
            ->assertSee('This action is not allowed.')
            ->assertNoRedirect();

        $this->assertTrue($household->members()->whereKey($owner->id)->exists());
        $this->assertSame('owner', DB::table('household_members')->where('household_id', $household->id)->where('user_id', $owner->id)->value('role'));
    }
}
