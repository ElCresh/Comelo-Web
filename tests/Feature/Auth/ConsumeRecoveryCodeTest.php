<?php

namespace Tests\Feature\Auth;

use App\Domain\Accounts\ConsumeRecoveryCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Tests\TestCase;

class ConsumeRecoveryCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_recovery_code_works_once_also_with_a_model_loaded_before_its_use(): void
    {
        Event::fake([RecoveryCodeReplaced::class]);
        $user = User::factory()->withTwoFactor()->create();
        $stale = User::find($user->id);

        $this->assertTrue(app(ConsumeRecoveryCode::class)($user, 'recovery-code-1'));
        $this->assertNotContains('recovery-code-1', $user->recoveryCodes());
        $this->assertCount(1, $user->fresh()->recoveryCodes());

        $this->assertFalse(app(ConsumeRecoveryCode::class)($user, 'recovery-code-1'));
        $this->assertFalse(app(ConsumeRecoveryCode::class)($stale, 'recovery-code-1'));
        $this->assertSame($user->recoveryCodes(), $user->fresh()->recoveryCodes());
        Event::assertDispatchedTimes(RecoveryCodeReplaced::class, 1);
    }

    public function test_unknown_codes_and_users_without_codes_are_refused(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $without = User::factory()->create();

        $this->assertFalse(app(ConsumeRecoveryCode::class)($user, 'wrong'));
        $this->assertFalse(app(ConsumeRecoveryCode::class)($user, ''));
        $this->assertFalse(app(ConsumeRecoveryCode::class)($without, 'recovery-code-1'));
        $this->assertSame(['recovery-code-1'], $user->fresh()->recoveryCodes());
    }
}
