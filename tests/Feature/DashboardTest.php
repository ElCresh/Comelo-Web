<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('home'))->assertRedirect(route('login'));
    }

    public function test_the_dashboard_is_the_pantry(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertRedirect(route('home'));
        $this->get(route('home'))->assertOk();
    }

    public function test_unverified_users_can_visit_the_pantry_when_verification_is_off(): void
    {
        $this->actingAs(User::factory()->unverified()->create());

        $this->get(route('home'))->assertOk();
    }
}
