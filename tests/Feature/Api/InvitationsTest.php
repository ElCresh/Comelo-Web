<?php

namespace Tests\Feature\Api;

use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class InvitationsTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    /** @return array{User, Household} */
    private function ownerWithHousehold(): array
    {
        $owner = User::factory()->create(['name' => 'Giulia']);
        $household = Household::factory()->withOwner($owner)->create(['name' => 'Casa Rossi']);

        return [$owner, $household];
    }

    /** @return array{string, string} id and token */
    private function invite(User $owner, Household $household): array
    {
        Sanctum::actingAs($owner);
        $response = $this->postJson("/api/v1/households/{$household->id}/invitations");
        $response->assertCreated();

        return [$response->json('id'), $response->json('token')];
    }

    public function test_token_is_stored_only_as_hash(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/households/{$household->id}/invitations");

        $response->assertCreated();
        $this->assertMatchesContract($response, 'post', '/households/{householdId}/invitations');
        $token = $response->json('token');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22,}$/', $token);
        $this->assertSame(config('app.url').'/invite/'.$token, $response->json('url'));

        $invitation = HouseholdInvitation::findOrFail($response->json('id'));
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertDatabaseMissing('household_invitations', ['token_hash' => $token]);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $invitation->expires_at->timestamp, 5);
        $this->assertSame($owner->id, $invitation->created_by);
    }

    public function test_preview_is_public_and_has_no_referrer(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        [, $token] = $this->invite($owner, $household);
        $this->app['auth']->forgetGuards();

        $response = $this->getJson("/api/v1/invitations/{$token}");

        $response->assertOk()
            ->assertJson(['household_name' => 'Casa Rossi', 'invited_by' => 'Giulia', 'valid' => true])
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertMatchesContract($response, 'get', '/invitations/{token}');
    }

    public function test_unknown_token_is_404_for_preview_and_accept(): void
    {
        $token = str_repeat('a', 22);

        $this->getJson("/api/v1/invitations/{$token}")->assertNotFound()->assertJsonPath('error', 'not_found');

        Sanctum::actingAs(User::factory()->create());
        $response = $this->postJson("/api/v1/invitations/{$token}/accept");
        $response->assertNotFound();
        $this->assertMatchesContract($response, 'post', '/invitations/{token}/accept');
    }

    public function test_accept_once(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        [, $token] = $this->invite($owner, $household);
        $guest = User::factory()->create();

        Sanctum::actingAs($guest);
        $response = $this->postJson("/api/v1/invitations/{$token}/accept");

        $response->assertOk()->assertJson([
            'id' => $household->id, 'name' => 'Casa Rossi', 'role' => 'member', 'member_count' => 2,
        ]);
        $this->assertMatchesContract($response, 'post', '/invitations/{token}/accept');
        $this->assertDatabaseHas('household_members', ['household_id' => $household->id, 'user_id' => $guest->id, 'role' => 'member']);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertNotFound();
        $this->getJson("/api/v1/invitations/{$token}")->assertOk()->assertJsonPath('valid', false);
    }

    public function test_accept_requires_authentication(): void
    {
        $this->postJson('/api/v1/invitations/'.str_repeat('a', 22).'/accept')->assertUnauthorized();
    }

    public function test_already_member_is_409(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        [, $token] = $this->invite($owner, $household);

        $response = $this->postJson("/api/v1/invitations/{$token}/accept");

        $response->assertStatus(409)->assertJsonPath('error', 'already_member');
        $this->assertMatchesContract($response, 'post', '/invitations/{token}/accept');
        $this->assertNull(HouseholdInvitation::first()->accepted_at);
    }

    public function test_expired_revoked_and_deleted_household_are_not_valid(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        [$expiredId, $expired] = $this->invite($owner, $household);
        [$revokedId, $revoked] = $this->invite($owner, $household);
        [, $gone] = $this->invite($owner, $household);

        HouseholdInvitation::whereKey($expiredId)->update(['expires_at' => now()->subSecond()]);
        $this->deleteJson("/api/v1/households/{$household->id}/invitations/{$revokedId}")->assertNoContent();
        $other = Household::factory()->withOwner($owner)->create();
        [, $inOther] = $this->invite($owner, $other);
        $other->delete();

        $guest = User::factory()->create();
        Sanctum::actingAs($guest);

        foreach ([$expired, $revoked, $inOther] as $token) {
            $this->getJson("/api/v1/invitations/{$token}")->assertOk()->assertJsonPath('valid', false);
            $this->postJson("/api/v1/invitations/{$token}/accept")->assertNotFound();
        }

        $this->assertDatabaseMissing('household_members', ['user_id' => $guest->id]);
        $this->assertNotNull($gone);
    }

    public function test_register_with_invitation_joins_both_households(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        [$id, $token] = $this->invite($owner, $household);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Marco', 'email' => 'marco@example.com', 'password' => 'correct horse battery',
            'device_name' => 'Pixel', 'invitation_token' => $token,
        ]);

        $response->assertCreated();
        $user = User::where('email', 'marco@example.com')->firstOrFail();
        $this->assertSame(2, $user->households()->count());
        $this->assertTrue($user->households()->whereKey($household->id)->exists());
        $this->assertSame($user->id, HouseholdInvitation::findOrFail($id)->accepted_by);
    }

    public function test_register_open_with_bad_invitation_is_422(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Marco', 'email' => 'marco@example.com', 'password' => 'correct horse battery',
            'device_name' => 'Pixel', 'invitation_token' => str_repeat('z', 22),
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('invitation_token');
        $this->assertMatchesContract($response, 'post', '/auth/register');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_closed_registration_with_valid_invitation_is_allowed(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        [, $token] = $this->invite($owner, $household);
        config(['comelo.registration_open' => false]);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Marco', 'email' => 'marco@example.com', 'password' => 'correct horse battery',
            'device_name' => 'Pixel', 'invitation_token' => $token,
        ])->assertCreated();

        $this->assertSame(2, User::where('email', 'marco@example.com')->firstOrFail()->households()->count());
    }

    public function test_closed_registration_with_expired_invitation_creates_nothing(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        [$id, $token] = $this->invite($owner, $household);
        HouseholdInvitation::whereKey($id)->update(['expires_at' => now()->subMinute()]);
        config(['comelo.registration_open' => false]);
        $users = User::count();
        $households = Household::count();

        foreach ([$token, str_repeat('z', 22), null] as $given) {
            $response = $this->postJson('/api/v1/auth/register', array_filter([
                'name' => 'Marco', 'email' => 'marco@example.com', 'password' => 'correct horse battery',
                'device_name' => 'Pixel', 'invitation_token' => $given,
            ]));
            $response->assertForbidden()->assertJsonPath('error', 'registration_closed');
        }

        $this->assertSame($users, User::count());
        $this->assertSame($households, Household::count());
    }

    public function test_only_owner_lists_creates_and_revokes(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        $member = User::factory()->create();
        $household->members()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);
        [$id] = $this->invite($owner, $household);

        $list = $this->getJson("/api/v1/households/{$household->id}/invitations");
        $list->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $id)->assertJsonMissingPath('0.token');
        $this->assertMatchesContract($list, 'get', '/households/{householdId}/invitations');

        Sanctum::actingAs($member);
        $this->getJson("/api/v1/households/{$household->id}/invitations")->assertForbidden();
        $this->postJson("/api/v1/households/{$household->id}/invitations")->assertForbidden();
        $this->deleteJson("/api/v1/households/{$household->id}/invitations/{$id}")->assertForbidden();

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/households/{$household->id}/invitations/{$id}")->assertNoContent();
        $this->getJson("/api/v1/households/{$household->id}/invitations")->assertOk()->assertJsonCount(0);
        $this->deleteJson("/api/v1/households/{$household->id}/invitations/{$id}")->assertNotFound();
    }

    public function test_uppercase_ids_revoke_the_invitation(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        [$id] = $this->invite($owner, $household);

        $this->deleteJson('/api/v1/households/'.strtoupper($household->id).'/invitations/'.strtoupper($id))->assertNoContent();
        $this->getJson("/api/v1/households/{$household->id}/invitations")->assertOk()->assertJsonCount(0);
    }

    public function test_preview_and_accept_are_rate_limited_per_ip(): void
    {
        $token = str_repeat('a', 22);

        for ($i = 0; $i < 20; $i++) {
            $this->getJson("/api/v1/invitations/{$token}")->assertNotFound();
        }

        $this->getJson("/api/v1/invitations/{$token}")->assertStatus(429);
    }

    public function test_already_member_in_italian_is_a_valid_json_409(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        [, $token] = $this->invite($owner, $household);

        $owner->update(['locale' => 'it']);

        $this->postJson("/api/v1/invitations/{$token}/accept")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Fai già parte di questa casa.');
    }

    public function test_every_language_file_is_valid_utf8(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(lang_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $this->assertTrue(mb_check_encoding(file_get_contents($file->getPathname()), 'UTF-8'), $file->getPathname());
        }
    }

    public function test_revoke_does_not_undo_an_acceptance(): void
    {
        [$owner, $household] = $this->ownerWithHousehold();
        [$id, $token] = $this->invite($owner, $household);
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertOk();

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/households/{$household->id}/invitations/{$id}")->assertNotFound();
        $this->assertNull(HouseholdInvitation::findOrFail($id)->revoked_at);
    }
}
