<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class MeTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    public function test_me_returns_the_person(): void
    {
        $user = Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/me');

        $response->assertOk()->assertExactJson(['id' => $user->id, 'name' => $user->name, 'email' => $user->email]);
        $this->assertMatchesContract($response, 'get', '/me');
    }

    public function test_name_change_needs_no_password(): void
    {
        $user = Sanctum::actingAs(User::factory()->create());

        $response = $this->patchJson('/api/v1/me', ['name' => 'Giulia R.']);

        $response->assertOk()->assertJsonPath('name', 'Giulia R.');
        $this->assertMatchesContract($response, 'patch', '/me');
        $this->assertSame('Giulia R.', $user->fresh()->name);
    }

    public function test_email_change_requires_current_password(): void
    {
        $user = Sanctum::actingAs(User::factory()->create(['email' => 'giulia@example.com']));

        $response = $this->patchJson('/api/v1/me', ['email' => 'giulia.r@example.com']);

        $response->assertStatus(422)->assertJsonValidationErrors(['current_password']);
        $this->assertMatchesContract($response, 'patch', '/me');
        $this->assertSame('giulia@example.com', $user->fresh()->email);

        $this->patchJson('/api/v1/me', ['email' => 'giulia.r@example.com', 'current_password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);
        $this->assertSame('giulia@example.com', $user->fresh()->email);

        $this->patchJson('/api/v1/me', ['email' => 'giulia.r@example.com', 'current_password' => 'password'])
            ->assertOk()
            ->assertJsonPath('email', 'giulia.r@example.com');
        $this->assertSame('giulia.r@example.com', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_email_change_rejects_a_taken_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        Sanctum::actingAs(User::factory()->create());

        $this->patchJson('/api/v1/me', ['email' => 'taken@example.com', 'current_password' => 'password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_email_change_rejects_an_email_without_a_real_domain(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->patchJson('/api/v1/me', ['email' => 'play@local', 'current_password' => 'password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }
}
