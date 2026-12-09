<?php

namespace Tests\Feature\Auth;

use App\Domain\Accounts\IssueToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Hashing\HashManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class IssueTokenTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Records each credential check run in the timebox, without waiting.
     */
    private function recordingTimebox(): Timebox
    {
        $timebox = new class extends Timebox
        {
            /** @var list<array{0: int, 1: bool}> */
            public array $calls = [];

            public function call(callable $callback, int $microseconds)
            {
                try {
                    return parent::call($callback, $microseconds);
                } finally {
                    $this->calls[] = [$microseconds, $this->earlyReturn];
                }
            }

            protected function usleep(int $microseconds)
            {
                // No waiting in the tests.
            }
        };
        $this->app->instance(Timebox::class, $timebox);

        return $timebox;
    }

    private function attempt(string $email, string $password): bool
    {
        try {
            app(IssueToken::class)(['email' => $email, 'password' => $password, 'device_name' => 'Pixel 8']);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    public function test_the_credential_check_has_the_minimum_duration_of_the_web_login_unless_it_succeeds(): void
    {
        $user = User::factory()->create();
        $timebox = $this->recordingTimebox();
        $duration = config('auth.timebox_duration', 200000);

        $this->assertFalse($this->attempt('nobody@example.com', 'password'));
        $this->assertFalse($this->attempt($user->email, 'wrong'));
        $this->assertTrue($this->attempt($user->email, 'password'));

        $this->assertSame([[$duration, false], [$duration, false], [$duration, true]], $timebox->calls);
    }

    public function test_without_a_working_cache_the_dummy_hash_is_still_made_once(): void
    {
        // Settings no earlier test used, so the hash kept by the process is a new one.
        config(['hashing.bcrypt.rounds' => 5]);
        $store = Cache::store();
        Cache::shouldReceive('rememberForever')->andThrow(new RuntimeException('cache down'));
        Cache::shouldReceive('driver')->andReturn($store);
        $hasher = new class($this->app) extends HashManager
        {
            public array $calls = ['check' => 0, 'make' => 0];

            public function check($value, $hashedValue, array $options = []): bool
            {
                $this->calls['check']++;

                return parent::check($value, $hashedValue, $options);
            }

            public function make($value, array $options = []): string
            {
                $this->calls['make']++;

                return parent::make($value, $options);
            }
        };
        Hash::swap($hasher);

        $this->assertFalse($this->attempt('nobody@example.com', 'password'));
        $this->assertFalse($this->attempt('nobody-else@example.com', 'password'));

        $this->assertSame(['check' => 2, 'make' => 1], $hasher->calls);
    }
}
