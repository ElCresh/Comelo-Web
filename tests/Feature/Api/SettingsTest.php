<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    private const SETTINGS = [
        'locale' => 'it',
        'timezone' => 'Europe/Rome',
        'showcase_threshold_days' => 10,
        'notifications_enabled' => false,
        'notification_time' => '07:30',
        'notification_scope' => 'threshold',
        'appearance' => 'dark',
    ];

    public function test_settings_have_defaults(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/me/settings');

        $response->assertOk()->assertExactJson([
            'locale' => 'en',
            'timezone' => 'UTC',
            'showcase_threshold_days' => 7,
            'notifications_enabled' => true,
            'notification_time' => '08:00',
            'notification_scope' => 'due_soon',
            'appearance' => 'system',
        ]);
        $this->assertMatchesContract($response, 'get', '/me/settings');
    }

    public function test_settings_replace_validates_against_contract(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->putJson('/api/v1/me/settings', [...self::SETTINGS, 'showcase_threshold_days' => 31]);

        $response->assertStatus(422)->assertJsonValidationErrors(['showcase_threshold_days']);
        $this->assertMatchesContract($response, 'put', '/me/settings');

        $response = $this->putJson('/api/v1/me/settings', self::SETTINGS);

        $response->assertOk()->assertExactJson(self::SETTINGS);
        $this->assertMatchesContract($response, 'put', '/me/settings');

        $this->getJson('/api/v1/me/settings')->assertOk()->assertExactJson(self::SETTINGS);
    }

    public function test_appearance_is_read_and_written(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me/settings')->assertOk()->assertJsonPath('appearance', 'system');

        $this->putJson('/api/v1/me/settings', [...self::SETTINGS, 'appearance' => 'dark'])
            ->assertOk()->assertJsonPath('appearance', 'dark');
        $this->assertSame('dark', $user->fresh()->appearance);

        $this->putJson('/api/v1/me/settings', [...self::SETTINGS, 'appearance' => 'night'])
            ->assertStatus(422)->assertJsonValidationErrors(['appearance']);

        $settings = self::SETTINGS;
        unset($settings['appearance']);
        $this->putJson('/api/v1/me/settings', $settings)
            ->assertStatus(422)->assertJsonValidationErrors(['appearance']);
    }

    public function test_settings_reject_an_unknown_time_zone(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/v1/me/settings', [...self::SETTINGS, 'timezone' => 'Mars/Olympus'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['timezone']);
    }

    public function test_settings_store_a_time_zone_alias_under_its_current_name_and_still_reject_an_unknown_name(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/me/settings', [...self::SETTINGS, 'timezone' => 'Asia/Calcutta'])->assertOk();
        $this->assertSame('Asia/Kolkata', $user->refresh()->timezone);

        $this->putJson('/api/v1/me/settings', [...self::SETTINGS, 'timezone' => 'Mars/Base'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['timezone']);
    }

    public function test_settings_require_every_field(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $settings = self::SETTINGS;
        unset($settings['notification_scope']);

        $this->putJson('/api/v1/me/settings', $settings)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['notification_scope']);
    }

    public function test_locale_of_the_person_wins_over_accept_language(): void
    {
        Sanctum::actingAs(User::factory()->create(['locale' => 'it']));

        $response = $this->putJson('/api/v1/me/settings', [], ['Accept-Language' => 'en']);

        $this->assertSame('Il campo locale è obbligatorio.', $response->json('errors.locale.0'));
    }
}
