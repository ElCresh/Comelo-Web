<?php

namespace Tests\Feature\Settings;

use App\Domain\Households\CreateInvitation;
use App\Domain\Pantry\ActiveHousehold;
use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class HouseholdPageTest extends TestCase
{
    use RefreshDatabase;

    private function household(User $owner, string $name = 'Casa'): Household
    {
        return Household::factory()->withOwner($owner)->state(['name' => $name])->create();
    }

    private function join(Household $household, User $user, ?string $joinedAt = null): void
    {
        $household->members()->attach($user->id, ['role' => 'member', 'joined_at' => $joinedAt ?? now()]);
    }

    private function page(Household $household)
    {
        return Livewire::test('pages::settings.household', ['household' => $household->id]);
    }

    private function roleOf(Household $household, User $user): ?string
    {
        return DB::table('household_members')->where('household_id', $household->id)->where('user_id', $user->id)->value('role');
    }

    public function test_the_page_has_one_main_one_heading_and_households_is_the_marked_item(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);

        $html = $this->actingAs($owner)->get(route('settings.household', $household->id))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/href="[^"]*settings\/households"[^>]*aria-current="page"/', $html);
        // On the phone the way back leads to the list of households.
        $this->assertMatchesRegularExpression('/href="[^"]*settings\/households"[^>]*comelo-settings__back/', $html);
        $this->assertStringContainsString('Households', $html);
        $this->assertStringNotContainsString('flux', $html);
    }

    public function test_a_person_outside_the_household_gets_a_404(): void
    {
        $household = $this->household(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->get(route('settings.household', $household->id))
            ->assertNotFound();

        $this->actingAs(User::factory()->create())
            ->get(route('settings.household', 'not-a-uuid'))
            ->assertNotFound();
    }

    public function test_the_owner_sees_the_controls_and_the_member_does_not(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);

        $this->actingAs($owner);
        $this->page($household)
            ->assertSeeHtml('data-test="rename-household"')
            ->assertSeeHtml('data-test="create-invitation"')
            ->assertSeeHtml('data-test="delete-household"')
            ->assertSeeHtml('data-test="remove-member"')
            ->assertSeeHtml('data-test="make-owner"')
            ->assertSeeHtml('data-test="leave-household"');

        $this->actingAs($member);
        $this->page($household)
            ->assertDontSeeHtml('data-test="rename-household"')
            ->assertDontSeeHtml('data-test="create-invitation"')
            ->assertDontSeeHtml('data-test="delete-household"')
            ->assertDontSeeHtml('data-test="remove-member"')
            ->assertDontSeeHtml('data-test="make-owner"')
            ->assertSeeHtml('data-test="leave-household"')
            ->assertSeeHtml('data-test="notifications-muted"');
    }

    public function test_the_owner_renames_the_household(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);

        $this->actingAs($owner);

        $this->page($household)
            ->set('name', 'New name')
            ->call('rename')
            ->assertHasNoErrors()
            ->assertSee('Saved.');

        $this->assertSame('New name', $household->refresh()->name);

        $this->page($household)->set('name', '')->call('rename')->assertHasErrors('name');
        $this->assertSame('New name', $household->refresh()->name);
    }

    public function test_the_owner_removes_a_member(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);

        $this->actingAs($owner);

        $this->page($household)->call('removeMember', $member->id)->assertHasNoErrors();

        $this->assertFalse($household->members()->whereKey($member->id)->exists());
        $this->assertTrue($household->members()->whereKey($owner->id)->exists());
    }

    public function test_the_owner_hands_the_household_over(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);

        $this->actingAs($owner);

        $this->page($household)->call('transferOwnership', $member->id);

        $this->assertSame('member', $this->roleOf($household, $owner));
        $this->assertSame('owner', $this->roleOf($household, $member));
    }

    public function test_handing_over_to_a_stranger_shows_an_error_and_changes_nothing(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $household = $this->household($owner);

        $this->actingAs($owner);

        $this->page($household)
            ->call('transferOwnership', $stranger->id)
            ->assertSeeHtml('comelo-notice--error')
            ->assertSee('The person is not a member of this household.');

        $this->assertSame('owner', $this->roleOf($household, $owner));
    }

    public function test_the_owner_deletes_the_household_and_the_next_one_becomes_active(): void
    {
        $owner = User::factory()->create();
        $first = $this->household($owner, 'First');
        $second = $this->household($owner, 'Second');
        // Make the order explicit: First joined earlier.
        DB::table('household_members')->where('household_id', $first->id)->update(['joined_at' => now()->subDay()]);
        DB::table('household_members')->where('household_id', $second->id)->update(['joined_at' => now()->subHour()]);
        $owner->forceFill(['web_household_id' => $first->id])->save();

        $this->actingAs($owner);

        $this->page($first)->call('deleteHousehold')->assertRedirect(route('settings.households'));

        $this->assertSoftDeleted($first);
        $this->assertSame($second->id, app(ActiveHousehold::class)->for($owner->refresh())->id);
    }

    public function test_after_deleting_the_only_household_none_is_active(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);
        $owner->forceFill(['web_household_id' => $household->id])->save();

        $this->actingAs($owner);

        $this->page($household)->call('deleteHousehold');

        $this->assertNull(app(ActiveHousehold::class)->for($owner->refresh()));
    }

    public function test_a_member_with_other_members_leaves_and_the_next_household_becomes_active(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $shared = $this->household($owner, 'Shared');
        $own = $this->household($member, 'Own');
        $this->join($shared, $member, now()->subDay()->toDateTimeString());
        DB::table('household_members')->where('household_id', $own->id)->update(['joined_at' => now()->subHour()]);
        $member->forceFill(['web_household_id' => $shared->id])->save();

        $this->actingAs($member);

        $this->page($shared)->call('leave')->assertRedirect(route('settings.households'));

        $this->assertFalse($shared->members()->whereKey($member->id)->exists());
        $this->assertNotSoftDeleted($shared);
        $this->assertSame($own->id, app(ActiveHousehold::class)->for($member->refresh())->id);
    }

    public function test_an_owner_who_leaves_passes_the_household_to_the_first_to_join(): void
    {
        $owner = User::factory()->create();
        $early = User::factory()->create();
        $late = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $late, now()->addMinute()->toDateTimeString());
        $this->join($household, $early, now()->subMinute()->toDateTimeString());

        $this->actingAs($owner);

        $this->page($household)->call('leave')->assertRedirect(route('settings.households'));

        $this->assertSame('owner', $this->roleOf($household, $early));
        $this->assertSame('member', $this->roleOf($household, $late));
    }

    public function test_the_last_member_cannot_leave_but_deletes_the_household(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);

        $this->actingAs($owner);

        $this->page($household)
            ->assertSeeHtml('data-test="leave-household"')
            ->assertSeeHtml('data-test="delete-household"')
            ->call('leave')
            ->assertSeeHtml('comelo-notice--error')
            ->assertSee('You are the last member of this household: delete it instead of leaving.')
            ->assertNoRedirect();

        $this->assertTrue($household->members()->whereKey($owner->id)->exists());
        $this->assertNotSoftDeleted($household);
    }

    public function test_the_owner_creates_an_invitation_and_the_link_is_shown_once(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);

        $this->actingAs($owner);

        $component = $this->page($household)->call('createInvitation');

        $invitation = $household->invitations()->firstOrFail();
        $html = $component->html();

        preg_match('~http[^"\s<]*/invite/[A-Za-z0-9_-]{22}~', $html, $found);
        $this->assertNotEmpty($found, 'The invitation link is on the page.');
        $this->assertSame(1, substr_count($html, $found[0]));
        $this->assertSame(hash('sha256', basename($found[0])), $invitation->token_hash);
        $component->assertSeeHtml('data-test="copy-invitation"');

        // Any later render drops the link.
        $component->call('$refresh');
        $this->assertStringNotContainsString($found[0], $component->html());
        $component->assertDontSeeHtml('data-test="copy-invitation"');

        $this->assertStringNotContainsString($found[0], $this->get(route('settings.household', $household->id))->getContent());
    }

    public function test_pending_invitations_show_only_their_expiry_and_a_way_to_cancel(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);
        ['invitation' => $pending, 'token' => $token] = app(CreateInvitation::class)($household, $owner);
        ['invitation' => $expired] = app(CreateInvitation::class)($household, $owner);
        $expired->forceFill(['expires_at' => now()->subDay()])->save();

        $this->actingAs($owner);

        $component = $this->page($household);
        $html = $component->html();

        $this->assertStringNotContainsString($token, $html);
        $this->assertStringNotContainsString($pending->token_hash, $html);
        $this->assertSame(1, substr_count($html, 'data-test="cancel-invitation"'));
        $component->assertSee('Expires');

        $component->call('cancelInvitation', $pending->id);

        $this->assertNotNull($pending->refresh()->revoked_at);
        $component->assertDontSeeHtml('data-test="cancel-invitation"');
    }

    public function test_an_invitation_of_another_household_cannot_be_cancelled(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);
        $elsewhere = $this->household(User::factory()->create(), 'Elsewhere');
        ['invitation' => $foreign] = app(CreateInvitation::class)($elsewhere, $elsewhere->members()->first());

        $this->actingAs($owner);

        $this->page($household)->call('cancelInvitation', $foreign->id);

        $this->assertNull($foreign->refresh()->revoked_at);
    }

    public function test_muting_changes_only_the_row_of_the_person_who_asks(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);
        $muted = fn (User $user) => (bool) DB::table('household_members')->where('household_id', $household->id)->where('user_id', $user->id)->value('notifications_muted');

        $this->actingAs($member);

        $this->page($household)->set('muted', true);

        $this->assertTrue($muted($member));
        $this->assertFalse($muted($owner));

        $this->page($household)->assertSet('muted', true)->set('muted', false);

        $this->assertFalse($muted($member));
    }

    public function test_a_member_who_calls_the_owner_actions_gets_the_forbidden_message_and_nothing_changes(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $other = User::factory()->create();
        $household = $this->household($owner, 'Original');
        $this->join($household, $member);
        $this->join($household, $other);
        ['invitation' => $invitation] = app(CreateInvitation::class)($household, $owner);

        $this->actingAs($member);

        $calls = [
            fn ($c) => $c->set('name', 'Hijacked')->call('rename'),
            fn ($c) => $c->call('removeMember', $other->id),
            fn ($c) => $c->call('removeMember', $owner->id),
            fn ($c) => $c->call('transferOwnership', $member->id),
            fn ($c) => $c->call('deleteHousehold'),
            fn ($c) => $c->call('createInvitation'),
            fn ($c) => $c->call('cancelInvitation', $invitation->id),
        ];

        foreach ($calls as $index => $call) {
            $component = $call($this->page($household));
            $component->assertSeeHtml('comelo-notice--error')->assertSee('This action is not allowed.');
            $component->assertNoRedirect();
            $this->assertStringNotContainsString('/invite/', $component->html(), "call $index");
        }

        $this->assertSame('Original', $household->refresh()->name);
        $this->assertNotSoftDeleted($household);
        $this->assertSame(3, $household->members()->count());
        $this->assertSame('owner', $this->roleOf($household, $owner));
        $this->assertSame(1, $household->invitations()->count());
        $this->assertNull($invitation->refresh()->revoked_at);
    }

    public function test_the_identifiers_of_the_page_cannot_be_written_by_the_client(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);

        $this->actingAs($owner);

        foreach (['householdId', 'invitationUrl', 'error', 'saved'] as $property) {
            try {
                $this->page($household)->set($property, 'x');
                $this->fail("$property can be written.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_an_action_after_losing_the_membership_is_a_404_and_changes_nothing(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner, 'Original');
        $this->join($household, $member);

        $this->actingAs($owner);
        $component = $this->page($household);

        // The page was opened by a member of the household, and later the person is no longer one.
        DB::table('household_members')->where('household_id', $household->id)->where('user_id', $owner->id)->delete();

        $component->call('deleteHousehold')->assertNotFound();

        $this->assertNotSoftDeleted($household);
    }

    public function test_a_page_opened_for_another_persons_household_is_a_404(): void
    {
        $household = $this->household(User::factory()->create());

        $this->actingAs(User::factory()->create());

        $this->page($household)->assertNotFound();
    }

    public function test_names_with_html_are_escaped_everywhere(): void
    {
        $owner = User::factory()->create(['name' => '<i>Owner</i>']);
        $member = User::factory()->create(['name' => '<b>Casa</b> member']);
        $household = $this->household($owner, '<b>Casa</b>');
        $this->join($household, $member);

        $this->actingAs($owner);

        $html = $this->get(route('settings.household', $household->id))->assertOk()->getContent();

        $this->assertStringNotContainsString('<b>Casa</b>', $html);
        $this->assertStringNotContainsString('<i>Owner</i>', $html);
        $this->assertStringContainsString('&lt;b&gt;Casa&lt;/b&gt; member', $html);
        // The confirmations name the household and the person, escaped too.
        $this->assertGreaterThanOrEqual(3, substr_count($html, '&lt;b&gt;Casa&lt;/b&gt;'));
    }
}
