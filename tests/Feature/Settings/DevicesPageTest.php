<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;
use Tests\TestCase;

class DevicesPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get(route('settings.devices'))->assertRedirect(route('login'));
    }

    public function test_the_page_has_one_main_one_heading_and_the_menu_marked(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('settings.devices'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/href="[^"]*settings\/devices"[^>]*aria-current="page"/', $html);
    }

    public function test_an_account_without_tokens_sees_the_empty_text(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::settings.devices')
            ->assertSee('No phone is signed in.')
            ->assertDontSee('data-test="devices"', false);
    }

    public function test_the_list_shows_own_devices_with_dates_and_never_the_token(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $user = User::factory()->create(['timezone' => 'Europe/Rome']);
        $android = $user->createToken('Comelo for Android');
        $android->accessToken->forceFill(['created_at' => '2026-12-03 10:00:00', 'last_used_at' => '2026-12-08 10:00:00'])->save();
        $ios = $user->createToken('<b>Comelo for iOS</b>');
        User::factory()->create()->createToken('Someone else phone');

        $this->actingAs($user);

        $html = Livewire::test('pages::settings.devices')
            ->assertSee('Comelo for Android')
            ->assertSee('&lt;b&gt;Comelo for iOS&lt;/b&gt;', false)
            ->assertDontSee('<b>Comelo for iOS</b>', false)
            ->assertSee('Signed in on December 3, 2026')
            ->assertSee('Last used 2 hours ago')
            ->assertSee('Never used')
            ->assertDontSee('Someone else phone')
            ->html();

        foreach ([$android, $ios] as $token) {
            [, $secret] = explode('|', $token->plainTextToken, 2);
            $this->assertStringNotContainsString($secret, $html);
            $this->assertStringNotContainsString($token->accessToken->token, $html);
        }

        // The newest token comes first.
        $this->assertLessThan(strpos($html, 'Comelo for Android'), strpos($html, 'Comelo for iOS'));
    }

    public function test_the_list_follows_the_account_language(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $user = User::factory()->create(['locale' => 'it', 'timezone' => 'Europe/Rome']);
        $user->createToken('Comelo for Android')->accessToken
            ->forceFill(['created_at' => '2026-12-03 10:00:00', 'last_used_at' => '2026-12-08 10:00:00'])->save();

        $this->actingAs($user)->get(route('settings.devices'))
            ->assertOk()
            ->assertSee('Dispositivi')
            ->assertSee('Collegato: 3 dicembre 2026')
            ->assertSee('Ultimo uso: 2 ore fa')
            ->assertSee('Disconnetti');
    }

    public function test_disconnect_asks_in_the_styled_sheet(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Comelo for Android')->accessToken;

        $this->actingAs($user);

        Livewire::test('pages::settings.devices')
            ->assertSeeHtml('data-test="confirm-disconnect-device"')
            ->assertSeeHtml('wire:click="disconnect('.$token->id.')"')
            ->assertDontSeeHtml('wire:confirm');
    }

    public function test_disconnecting_revokes_the_token_and_the_phone_gets_a_401(): void
    {
        $user = User::factory()->create();
        $kept = $user->createToken('Comelo for iOS');
        $revoked = $user->createToken('Comelo for Android');

        $this->actingAs($user);

        Livewire::test('pages::settings.devices')
            ->call('disconnect', $revoked->accessToken->id)
            ->assertSee('Comelo for Android disconnected.')
            ->assertSee('Comelo for iOS');

        $this->assertNull(PersonalAccessToken::find($revoked->accessToken->id));
        $this->assertNotNull(PersonalAccessToken::find($kept->accessToken->id));

        $this->app['auth']->forgetGuards();
        $this->withToken($revoked->plainTextToken)->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($kept->plainTextToken)->getJson('/api/v1/me')->assertOk();
    }

    public function test_a_token_of_someone_else_cannot_be_revoked(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create()->createToken('Their phone');

        $this->actingAs($user);

        Livewire::test('pages::settings.devices')
            ->call('disconnect', $other->accessToken->id)
            ->assertDontSee('disconnected.');

        $this->assertNotNull(PersonalAccessToken::find($other->accessToken->id));
    }
}
