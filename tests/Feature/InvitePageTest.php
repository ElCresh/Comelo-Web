<?php

namespace Tests\Feature;

use App\Domain\Households\CreateInvitation;
use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvitePageTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{Household, string} */
    private function invitation(): array
    {
        $owner = User::factory()->create(['name' => 'Giulia']);
        $household = Household::factory()->withOwner($owner)->create(['name' => 'Casa Rossi']);
        ['token' => $token] = app(CreateInvitation::class)($household, $owner);

        return [$household, $token];
    }

    public function test_guest_sees_the_invitation_and_sign_in_does_not_join_by_itself(): void
    {
        [$household, $token] = $this->invitation();
        $user = User::factory()->create();

        $this->get("/invite/{$token}")
            ->assertOk()
            ->assertSee('Casa Rossi')
            ->assertSee('Giulia')
            ->assertSee(route('register'), false)
            ->assertSee(route('login'), false)
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSessionHas('invitation_token', $token);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('invite.show', ['token' => $token]));

        $this->assertDatabaseMissing('household_members', ['household_id' => $household->id, 'user_id' => $user->id]);

        $this->get("/invite/{$token}")->assertOk()->assertSee('Join the household');
        $this->assertNull(session('invitation_token'));

        $this->post("/invite/{$token}/accept")->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('household_members', ['household_id' => $household->id, 'user_id' => $user->id]);
    }

    public function test_accept_route_requires_verified_email_when_verification_is_on(): void
    {
        $this->assertContains('auth', app('router')->getRoutes()->getByName('invite.accept')->gatherMiddleware());
    }

    public function test_registration_after_invite_page_joins_the_household(): void
    {
        [$household, $token] = $this->invitation();

        $this->get("/invite/{$token}");
        $this->post(route('register.store'), [
            'name' => 'Marco', 'email' => 'marco@example.com',
            'password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery',
        ])->assertRedirect(route('home', absolute: false));

        $user = User::where('email', 'marco@example.com')->firstOrFail();
        $this->assertSame(2, $user->households()->count());
        $this->assertTrue($user->households()->whereKey($household->id)->exists());
        $this->assertNull(session('invitation_token'));
    }

    public function test_signed_in_person_sees_the_invitation_and_accepts_it(): void
    {
        [$household, $token] = $this->invitation();
        $user = User::factory()->create();

        $this->actingAs($user)->get("/invite/{$token}")
            ->assertOk()
            ->assertSee('Casa Rossi')
            ->assertSee('Giulia')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->actingAs($user)->post("/invite/{$token}/accept")->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('household_members', ['household_id' => $household->id, 'user_id' => $user->id]);
    }

    public function test_accepting_while_signed_in_makes_the_joined_household_the_active_one(): void
    {
        [$household, $token] = $this->invitation();
        $user = User::factory()->create();
        Household::factory()->withOwner($user)->create();

        $this->actingAs($user)->post("/invite/{$token}/accept")->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame($household->id, $user->fresh()->web_household_id);
    }

    public function test_unknown_token_is_404_with_no_referrer(): void
    {
        $this->get('/invite/'.str_repeat('a', 22))
            ->assertNotFound()
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_invalid_invitation_is_not_kept_for_registration(): void
    {
        [, $token] = $this->invitation();
        HouseholdInvitation::query()->update(['revoked_at' => now()]);

        $this->get("/invite/{$token}")->assertOk()->assertSee('no longer valid');
        $this->assertNull(session('invitation_token'));
    }

    public function test_login_returns_to_the_invitation(): void
    {
        [, $token] = $this->invitation();
        $user = User::factory()->create();

        $this->get("/invite/{$token}")->assertOk();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('invite.show', ['token' => $token]));
    }

    public function test_registration_with_invitation_lands_in_that_household(): void
    {
        [$household, $token] = $this->invitation();

        $this->get("/invite/{$token}");
        $this->post(route('register.store'), [
            'name' => 'Marco', 'email' => 'marco@example.com',
            'password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery',
        ])->assertRedirect('/');

        $user = User::where('email', 'marco@example.com')->firstOrFail();
        $this->assertSame($household->id, $user->web_household_id);
    }

    public function test_expired_invitation_page_says_so(): void
    {
        [, $token] = $this->invitation();
        $invitation = HouseholdInvitation::query()->sole();

        foreach ([
            ['expires_at' => now()->subDay()],
            ['expires_at' => now()->addDay(), 'accepted_at' => now(), 'accepted_by' => User::factory()->create()->id],
            ['accepted_at' => null, 'accepted_by' => null, 'revoked_at' => now()],
        ] as $change) {
            $invitation->forceFill($change)->save();

            $this->get("/invite/{$token}")
                ->assertOk()
                ->assertSee('no longer valid')
                ->assertDontSee('Casa Rossi')
                ->assertDontSee('Giulia')
                ->assertDontSee(route('register'), false);
        }
    }

    public function test_invitation_page_has_one_main_and_one_heading_and_no_flux(): void
    {
        [, $token] = $this->invitation();

        $html = $this->get("/invite/{$token}")->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringNotContainsString('<flux:', $html);
        $this->assertStringNotContainsString('data-flux', $html);
        $this->assertSame(1, substr_count($html, '<html'));
        $this->assertStringContainsString('no-referrer', $html);
    }
}
