<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\GrantAdmin;
use App\Domain\Admin\LastAdmin;
use App\Domain\Admin\RevokeAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_grants_and_revokes(): void
    {
        $other = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['email' => 'a@example.com']);

        $this->artisan('comelo:admin', ['email' => 'a@example.com'])->assertExitCode(0);
        $this->assertTrue($user->refresh()->is_admin);

        $this->artisan('comelo:admin', ['email' => 'a@example.com', '--revoke' => true])->assertExitCode(0);
        $this->assertFalse($user->refresh()->is_admin);
        $this->assertTrue($other->refresh()->is_admin);
    }

    public function test_command_trims_and_lowercases_the_email(): void
    {
        $user = User::factory()->create(['email' => 'you@example.com']);

        $this->artisan('comelo:admin', ['email' => '  You@Example.com '])->assertExitCode(0);

        $this->assertTrue($user->refresh()->is_admin);
    }

    public function test_command_fails_for_an_unknown_email(): void
    {
        $this->artisan('comelo:admin', ['email' => 'nobody@example.com'])->assertFailed();
    }

    public function test_cannot_revoke_the_last_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'email' => 'last@example.com']);

        $this->artisan('comelo:admin', ['email' => 'last@example.com', '--revoke' => true])->assertFailed();
        $this->assertTrue($admin->refresh()->is_admin);

        $this->expectException(LastAdmin::class);
        app(RevokeAdmin::class)($admin);
    }

    public function test_revoke_keeps_one_admin_under_concurrent_revokes(): void
    {
        $first = User::factory()->create(['is_admin' => true]);
        $second = User::factory()->create(['is_admin' => true]);
        // Both models were loaded while two admins existed.
        $staleSecond = User::find($second->id);

        app(RevokeAdmin::class)($first);

        try {
            app(RevokeAdmin::class)($staleSecond);
            $this->fail('The last admin was revoked.');
        } catch (LastAdmin) {
            $this->assertSame(1, User::where('is_admin', true)->count());
        }
    }

    public function test_grant_is_idempotent(): void
    {
        $user = User::factory()->create();

        app(GrantAdmin::class)($user);
        app(GrantAdmin::class)($user);

        $this->assertTrue($user->refresh()->is_admin);
    }

    public function test_last_admin_deleting_the_account_sees_the_warning(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);

        Livewire::test('pages::settings.account')
            ->assertSee('This instance will have no administrators.');

        User::factory()->create(['is_admin' => true]);

        Livewire::test('pages::settings.account')
            ->assertDontSee('This instance will have no administrators.');

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::settings.account')
            ->assertDontSee('This instance will have no administrators.');
    }
}
