<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_six_settings_of_the_contract_are_saved(): void
    {
        $user = User::factory()->create(['appearance' => 'dark']);

        $this->actingAs($user);

        Livewire::test('pages::settings.preferences')
            ->set('locale', 'it')
            ->set('timezone', 'Europe/Rome')
            ->set('showcase_threshold_days', 14)
            ->set('notifications_enabled', false)
            ->set('notification_time', '19:30')
            ->set('notification_scope', 'threshold')
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertSame('it', $user->locale);
        $this->assertSame('Europe/Rome', $user->timezone);
        $this->assertSame(14, $user->showcase_threshold_days);
        $this->assertFalse($user->notifications_enabled);
        $this->assertSame('19:30', $user->notification_time);
        $this->assertSame('threshold', $user->notification_scope);
        $this->assertSame('dark', $user->appearance, 'Preferences leave the appearance as it is.');
    }

    public function test_the_values_are_read_from_the_account(): void
    {
        $this->actingAs(User::factory()->create(['timezone' => 'Europe/Rome', 'showcase_threshold_days' => 3]));

        Livewire::test('pages::settings.preferences')
            ->assertSet('timezone', 'Europe/Rome')
            ->assertSet('showcase_threshold_days', 3);
    }

    public function test_values_the_contract_refuses_are_refused_on_their_field(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        foreach ([
            ['showcase_threshold_days', 31],
            ['showcase_threshold_days', 0],
            ['timezone', 'Mars/Olympus'],
            ['notification_time', '24:00'],
            ['notification_scope', 'always'],
            ['locale', 'fr'],
        ] as [$field, $value]) {
            Livewire::test('pages::settings.preferences')
                ->set($field, $value)
                ->call('save')
                ->assertHasErrors([$field]);
        }

        $this->assertSame(7, $user->refresh()->showcase_threshold_days);
        $this->assertSame('UTC', $user->timezone);
    }

    public function test_a_time_zone_alias_is_accepted_and_rendered(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.preferences')
            ->set('timezone', 'Asia/Calcutta')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Asia/Calcutta', $user->refresh()->timezone);

        $this->get(route('settings.preferences'))
            ->assertOk()
            ->assertSee('<option value="Asia/Calcutta"', false)
            ->assertSee('Asia/Calcutta');
    }

    public function test_an_account_in_utc_gets_the_time_zone_suggestion_row(): void
    {
        $this->actingAs(User::factory()->create(['timezone' => 'UTC']));

        $this->get(route('settings.preferences'))->assertOk()->assertSee('data-timezone-suggestion', false);
    }

    public function test_an_account_with_a_chosen_zone_gets_no_suggestion(): void
    {
        $this->actingAs(User::factory()->create(['timezone' => 'Europe/Rome']));

        $this->get(route('settings.preferences'))->assertOk()->assertDontSee('data-timezone-suggestion', false);
    }

    public function test_notifications_say_that_they_come_from_the_app(): void
    {
        config(['app.name' => 'Pantry Test']);

        $this->actingAs(User::factory()->create());

        $this->get(route('settings.preferences'))
            ->assertOk()
            ->assertSee('Notifications are sent by the Pantry Test mobile app.');
    }

    public function test_the_page_has_one_main_and_one_heading(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('settings.preferences'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<main'));
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_errors_name_the_field_by_its_label(): void
    {
        $this->actingAs(User::factory()->create());

        $days = Livewire::test('pages::settings.preferences')
            ->set('showcase_threshold_days', 31)
            ->call('save')
            ->errors()->first('showcase_threshold_days');

        $this->assertStringContainsString('Days before the showcase', $days);
        $this->assertStringNotContainsString('showcase_threshold_days', $days);

        $zone = Livewire::test('pages::settings.preferences')
            ->set('timezone', 'Mars/Olympus')
            ->call('save')
            ->errors()->first('timezone');

        $this->assertStringContainsString('Time zone', $zone);

        app()->setLocale('it');

        $italian = Livewire::test('pages::settings.preferences')
            ->set('notification_time', '24:00')
            ->call('save')
            ->errors()->first('notification_time');

        $this->assertStringContainsString('Ora della notifica', $italian);
        $this->assertStringNotContainsString('notification_time', $italian);
    }
}
