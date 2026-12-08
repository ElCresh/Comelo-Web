<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $attributes = []): User
    {
        return User::factory()->create(['is_admin' => true] + $attributes);
    }

    public function test_guest_is_sent_to_the_site_login(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));

        $this->assertSame(url('/admin'), session('url.intended'));
    }

    public function test_non_admin_gets_404(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertNotFound();
    }

    public function test_admin_sees_the_panel(): void
    {
        $this->actingAs($this->admin())->get('/admin')->assertOk();
    }

    public function test_unverified_admin_gets_404_when_verification_is_on(): void
    {
        config(['comelo.email_verification' => true]);

        $this->actingAs($this->admin(['email_verified_at' => null]))->get('/admin')->assertNotFound();
    }

    public function test_settings_menu_shows_administration_only_to_admins(): void
    {
        $this->actingAs(User::factory()->create())->get(route('settings'))
            ->assertOk()->assertDontSee('Administration');

        $this->actingAs($this->admin())->get(route('settings'))
            ->assertOk()->assertSee('Administration')->assertSee('/admin');
    }

    public function test_is_admin_is_not_in_the_api_user(): void
    {
        $user = $this->admin();
        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/v1/me')->assertOk()->assertJsonMissingPath('is_admin');
        $this->assertArrayNotHasKey('is_admin', $user->toArray());
    }
}
