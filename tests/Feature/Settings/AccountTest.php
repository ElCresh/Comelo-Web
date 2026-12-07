<?php

namespace Tests\Feature\Settings;

use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Livewire\Livewire;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_page_is_displayed_with_one_main_and_one_heading(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('settings.account'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_name_can_be_changed(): void
    {
        $user = User::factory()->create(['name' => 'Before']);

        $this->actingAs($user);

        Livewire::test('pages::settings.account')
            ->set('name', 'After')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertSame('After', $user->refresh()->name);
    }

    public function test_changing_the_email_clears_its_verification(): void
    {
        config(['comelo.email_verification' => true]);

        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.account')
            ->set('email', 'new@example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_is_unchanged_when_the_email_is_unchanged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.account')
            ->set('name', 'Test User')
            ->set('email', $user->email)
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_an_email_in_use_is_refused_on_the_field(): void
    {
        $taken = User::factory()->create();

        $this->actingAs(User::factory()->create());

        Livewire::test('pages::settings.account')
            ->set('email', $taken->email)
            ->call('updateProfileInformation')
            ->assertHasErrors(['email']);
    }

    public function test_the_account_can_be_deleted_with_the_right_password_through_the_domain_rules(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $household = Household::factory()->withOwner($user)->create();
        $household->members()->attach($other->id, ['role' => 'member', 'joined_at' => now()->addMinute()]);

        $this->actingAs($user);

        Livewire::test('pages::settings.account')
            ->set('password', 'password')
            ->call('deleteAccount')
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertNull($user->fresh());
        $this->assertFalse(auth()->check());
        $this->assertSame('owner', $household->members()->whereKey($other->id)->first()->pivot->role);
    }

    public function test_deleting_the_account_forgets_the_remember_me_cookie(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.account')
            ->set('password', 'password')
            ->call('deleteAccount')
            ->assertHasNoErrors();

        $recaller = Auth::guard()->getRecallerName();
        $queued = [];
        foreach (Cookie::getQueuedCookies() as $cookie) {
            $queued[$cookie->getName()] = $cookie;
        }

        $this->assertArrayHasKey($recaller, $queued);
        $this->assertLessThan(time(), $queued[$recaller]->getExpiresTime());
    }

    public function test_the_account_is_kept_with_the_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.account')
            ->set('password', 'wrong-password')
            ->call('deleteAccount')
            ->assertHasErrors(['password']);

        $this->assertNotNull($user->fresh());
    }

    public function test_deletion_asks_for_confirmation_in_a_sheet_not_in_the_browser(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('settings.account'))->assertOk()->getContent();

        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringNotContainsString('wire:confirm', $html);
    }
}
