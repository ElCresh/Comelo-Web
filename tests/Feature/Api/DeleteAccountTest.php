<?php

namespace Tests\Feature\Api;

use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class DeleteAccountTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    public function test_delete_account_requires_the_current_password(): void
    {
        $user = Sanctum::actingAs(User::factory()->create());

        $missing = $this->deleteJson('/api/v1/me');
        $missing->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->assertMatchesContract($missing, 'delete', '/me');

        $this->deleteJson('/api/v1/me', ['password' => 'wrong'])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->assertNotNull($user->fresh());
    }

    public function test_delete_account_applies_owner_rules_and_keeps_operations(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $shared = Household::factory()->withOwner($user)->create();
        $shared->members()->attach($other->id, ['role' => 'member', 'joined_at' => now()]);
        $alone = Household::factory()->withOwner($user)->create();
        $joined = Household::factory()->withOwner($other)->create();
        $joined->members()->attach($user->id, ['role' => 'member', 'joined_at' => now()]);

        DB::table('operations')->insert([
            'id' => '11111111-1111-4111-8111-111111111111',
            'household_id' => $shared->id,
            'user_id' => $user->id,
            'type' => 'place.create',
            'data' => '{}',
            'occurred_at' => now(),
            'received_at' => now(),
            'status' => 'applied',
        ]);
        DB::table('household_invitations')->insert([
            'id' => '22222222-2222-4222-8222-222222222222',
            'household_id' => $shared->id,
            'token_hash' => str_repeat('a', 64),
            'created_by' => $user->id,
            'expires_at' => now()->addDay(),
            'accepted_by' => $other->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user->createToken('phone');
        Sanctum::actingAs($user);

        $response = $this->deleteJson('/api/v1/me', ['password' => 'password']);

        $response->assertNoContent();
        $this->assertMatchesContract($response, 'delete', '/me');
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame('owner', $shared->members()->whereKey($other->id)->first()->pivot->role);
        $this->assertSoftDeleted($alone);
        $this->assertNotSoftDeleted($joined);
        $this->assertDatabaseHas('operations', ['id' => '11111111-1111-4111-8111-111111111111', 'user_id' => null]);
        $this->assertDatabaseHas('household_invitations', ['id' => '22222222-2222-4222-8222-222222222222', 'created_by' => null, 'accepted_by' => $other->id]);
        $this->assertDatabaseMissing('household_members', ['user_id' => $user->id]);
    }
}
