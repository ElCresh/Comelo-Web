<?php

namespace Tests\Feature\Households;

use App\Domain\Households\CancelInvitation;
use App\Domain\Households\DeleteHousehold;
use App\Domain\Households\HouseholdFor;
use App\Domain\Households\HouseholdList;
use App\Domain\Households\PendingInvitations;
use App\Domain\Households\RemoveMember;
use App\Domain\Households\RemoveMemberAs;
use App\Domain\Households\RequireOwner;
use App\Domain\Households\SetNotificationsMuted;
use App\Domain\Households\TransferOwnership;
use App\Exceptions\CodedHttpException;
use App\Models\Household;
use App\Models\Place;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class DomainTest extends TestCase
{
    use RefreshDatabase;

    private function household(User $owner, ?string $name = null): Household
    {
        $household = Household::factory()->withOwner($owner);

        return ($name === null ? $household : $household->state(['name' => $name]))->create();
    }

    private function join(Household $household, User $user, string $role = 'member'): void
    {
        $household->members()->attach($user->id, ['role' => $role, 'joined_at' => now()]);
    }

    private function assertCoded(int $status, string $code, callable $callback): void
    {
        try {
            $callback();
        } catch (CodedHttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
            $this->assertSame($code, $e->errorCode);

            return;
        }

        $this->fail('Expected a CodedHttpException.');
    }

    public function test_household_list_counts_members_and_places_and_skips_deleted_households(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $b = $this->household($user, 'Beta');
        $a = $this->household($user, 'Alpha');
        $gone = $this->household($user, 'Gone');
        $this->join($a, $other);
        Place::factory()->count(2)->create(['household_id' => $a->id]);
        Place::factory()->create(['household_id' => $a->id])->delete();
        Place::factory()->create(['household_id' => $gone->id]);
        $gone->delete();
        $this->household($other, 'Not mine');

        $list = app(HouseholdList::class)($user);

        $this->assertSame(['Alpha', 'Beta'], $list->pluck('name')->all());
        $this->assertSame(2, (int) $list[0]->members_count);
        $this->assertSame(2, (int) $list[0]->places_count);
        $this->assertSame(1, (int) $list[1]->members_count);
        $this->assertSame(0, (int) $list[1]->places_count);
        $this->assertSame('owner', $list[0]->pivot->role);
        $this->assertSame($b->id, $list[1]->id);
    }

    public function test_require_owner_passes_for_owner_and_refuses_member(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);

        app(RequireOwner::class)(app(HouseholdFor::class)($owner, $household->id), $owner);
        $this->assertCoded(403, 'forbidden', fn () => app(RequireOwner::class)(app(HouseholdFor::class)($member, $household->id), $member));
    }

    public function test_require_owner_refuses_a_membership_that_is_not_the_actors(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);

        // The owner's membership, handed over with the member as the actor.
        $ownersHousehold = app(HouseholdFor::class)($owner, $household->id);
        $this->assertCoded(403, 'forbidden', fn () => app(RequireOwner::class)($ownersHousehold, $member));

        // No membership at all.
        $this->assertCoded(403, 'forbidden', fn () => app(RequireOwner::class)(Household::findOrFail($household->id), $owner));
    }

    public function test_remove_member_as_refuses_a_membership_that_is_not_the_actors(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $other = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);
        $this->join($household, $other);

        // The owner's pivot with the member as the actor: it must not allow removing someone else.
        $ownersHousehold = app(HouseholdFor::class)($owner, $household->id);
        $this->assertCoded(403, 'forbidden', fn () => app(RemoveMemberAs::class)($ownersHousehold, $member, $other->id));
        $this->assertCoded(403, 'forbidden', fn () => app(RemoveMemberAs::class)(Household::findOrFail($household->id), $owner, $other->id));

        $this->assertTrue($household->members()->whereKey($other->id)->exists());
    }

    public function test_member_leaves_on_their_own(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);

        app(RemoveMemberAs::class)(app(HouseholdFor::class)($member, $household->id), $member, $member->id);

        $this->assertFalse($household->members()->whereKey($member->id)->exists());
    }

    public function test_owner_removes_a_member(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);

        app(RemoveMemberAs::class)(app(HouseholdFor::class)($owner, $household->id), $owner, $member->id);

        $this->assertFalse($household->members()->whereKey($member->id)->exists());
        $this->assertTrue($household->members()->whereKey($owner->id)->exists());
    }

    public function test_member_cannot_remove_another_member(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);

        $this->assertCoded(403, 'forbidden', fn () => app(RemoveMemberAs::class)(app(HouseholdFor::class)($member, $household->id), $member, $owner->id));
        $this->assertTrue($household->members()->whereKey($owner->id)->exists());
    }

    public function test_unknown_member_is_not_found(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $household = $this->household($owner);

        $this->expectException(ModelNotFoundException::class);
        app(RemoveMemberAs::class)(app(HouseholdFor::class)($owner, $household->id), $owner, $stranger->id);
    }

    public function test_the_last_member_cannot_leave(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);

        $this->assertCoded(409, 'last_member', fn () => app(RemoveMemberAs::class)(app(HouseholdFor::class)($owner, $household->id), $owner, $owner->id));

        $this->assertTrue($household->members()->whereKey($owner->id)->exists());
        $this->assertNotSoftDeleted($household);
    }

    public function test_remove_member_still_deletes_an_emptied_household(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);

        app(RemoveMember::class)($household, $owner);

        $this->assertSoftDeleted($household);
    }

    public function test_two_members_leaving_at_once_leave_one_member(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);
        // The owner's request loaded the household while both were members.
        $ownersView = app(HouseholdFor::class)($owner, $household->id);
        $deleteHousehold = app(DeleteHousehold::class);

        // The member's leave commits after the owner's request started but before it takes the lock.
        $this->app->bind(RemoveMember::class, fn () => new class($deleteHousehold, $household, $member) extends RemoveMember
        {
            private bool $raced = false;

            public function __construct(DeleteHousehold $deleteHousehold, private Household $household, private User $member)
            {
                parent::__construct($deleteHousehold);
            }

            public function __invoke(Household $household, User $member, ?Closure $check = null): void
            {
                if (! $this->raced) {
                    $this->raced = true;
                    parent::__invoke($this->household, $this->member);
                }

                parent::__invoke($household, $member, $check);
            }
        });

        $this->assertCoded(409, 'last_member', fn () => app(RemoveMemberAs::class)($ownersView, $owner, $owner->id));

        $this->assertSame([$owner->id], $household->members()->pluck('users.id')->all());
        $this->assertNotSoftDeleted($household);
    }

    public function test_an_owner_who_handed_over_the_role_cannot_remove_from_a_stale_page(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $household = $this->household($owner);
        $this->join($household, $member);
        $staleView = app(HouseholdFor::class)($owner, $household->id);

        app(TransferOwnership::class)($household, $owner->id, $member->id);

        $this->assertCoded(403, 'forbidden', fn () => app(RemoveMemberAs::class)($staleView, $owner, $member->id));
        $this->assertTrue($household->members()->whereKey($member->id)->exists());
    }

    public function test_set_notifications_muted(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);

        app(SetNotificationsMuted::class)($owner, $household, true);
        $this->assertTrue((bool) app(HouseholdFor::class)($owner, $household->id)->pivot->notifications_muted);

        app(SetNotificationsMuted::class)($owner, $household, false);
        $this->assertFalse((bool) app(HouseholdFor::class)($owner, $household->id)->pivot->notifications_muted);
    }

    private function invitation(Household $household, User $by, array $attributes = []): string
    {
        return $household->invitations()->create($attributes + [
            'token_hash' => hash('sha256', fake()->uuid()),
            'created_by' => $by->id,
            'expires_at' => now()->addDay(),
        ])->id;
    }

    public function test_pending_invitations_exclude_used_revoked_and_expired_ones(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);
        $first = $this->invitation($household, $owner, ['created_at' => now()->subHour()]);
        $second = $this->invitation($household, $owner, ['created_at' => now()]);
        $this->invitation($household, $owner, ['accepted_at' => now(), 'accepted_by' => $owner->id]);
        $this->invitation($household, $owner, ['revoked_at' => now()]);
        $this->invitation($household, $owner, ['expires_at' => now()->subMinute()]);

        $this->assertSame([$first, $second], app(PendingInvitations::class)($household)->pluck('id')->all());
    }

    public function test_cancel_invitation_revokes_once_and_rejects_bad_ids(): void
    {
        $owner = User::factory()->create();
        $household = $this->household($owner);
        $id = $this->invitation($household, $owner);

        app(CancelInvitation::class)($household, strtoupper($id));
        $this->assertNotNull($household->invitations()->whereKey($id)->value('revoked_at'));

        foreach ([$id, 'not-a-uuid', (string) Str::uuid()] as $bad) {
            try {
                app(CancelInvitation::class)($household, $bad);
                $this->fail('Expected a 404.');
            } catch (NotFoundHttpException) {
                $this->assertTrue(true);
            }
        }
    }
}
