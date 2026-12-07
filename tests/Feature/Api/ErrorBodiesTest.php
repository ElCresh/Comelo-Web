<?php

namespace Tests\Feature\Api;

use App\Domain\Contract\ContractValidator;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class ErrorBodiesTest extends TestCase
{
    use AssertsContract, RefreshDatabase;

    public function test_unauthenticated_is_401_error_body(): void
    {
        $response = $this->get('/api/v1/me');

        $response->assertStatus(401)->assertJson(['error' => 'unauthenticated']);
        $this->assertNotEmpty($response->json('message'));
        $this->assertMatchesContract($response, 'get', '/me');
    }

    public function test_unauthenticated_message_follows_accept_language(): void
    {
        $response = $this->get('/api/v1/me', ['Accept-Language' => 'it']);

        $response->assertStatus(401)->assertJson(['error' => 'unauthenticated', 'message' => 'Non autenticato.']);
    }

    public function test_unknown_route_is_404_error_body(): void
    {
        $response = $this->get('/api/v1/nope');

        $response->assertStatus(404)->assertJson(['error' => 'not_found']);
        $this->assertErrorBody($response->getContent());
    }

    public function test_wrong_method_is_405_error_body(): void
    {
        $response = $this->putJson('/api/v1/instance');

        $response->assertStatus(405)->assertJson(['error' => 'method_not_allowed']);
        $this->assertErrorBody($response->getContent());
    }

    public function test_rate_limit_is_429_with_retry_after(): void
    {
        $credentials = ['email' => 'nobody@example.com', 'password' => 'wrong', 'device_name' => 'Pixel 8'];

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/token', $credentials)->assertStatus(422);
        }

        $response = $this->postJson('/api/v1/auth/token', $credentials);

        $response->assertStatus(429)
            ->assertJson(['error' => 'too_many_requests'])
            ->assertHeader('Retry-After');
        $this->assertMatchesContract($response, 'post', '/auth/token');
    }

    public function test_authorization_failure_is_403_error_body(): void
    {
        Route::get('/api/v1/_test/forbidden', fn () => throw new AuthorizationException('Secret detail.'));

        $response = $this->get('/api/v1/_test/forbidden');

        $response->assertStatus(403)->assertExactJson(['error' => 'forbidden', 'message' => 'This action is not allowed.']);
    }

    public function test_missing_model_is_404_error_body(): void
    {
        Route::get('/api/v1/_test/missing', fn () => User::findOrFail(999));

        $this->get('/api/v1/_test/missing')->assertStatus(404)->assertExactJson(['error' => 'not_found', 'message' => 'Not found.']);
    }

    public function test_unexpected_failure_is_500_error_body_without_details(): void
    {
        Route::get('/api/v1/_test/boom', fn () => throw new RuntimeException('Secret detail.'));

        $response = $this->get('/api/v1/_test/boom');

        $response->assertStatus(500)->assertExactJson(['error' => 'server_error', 'message' => 'Server error.']);
    }

    public function test_http_response_exception_returns_its_own_response(): void
    {
        // Thrown from middleware: the route action itself catches it before the exception handler.
        $this->app->instance('test.responds-early', new class
        {
            public function handle(): never
            {
                throw new HttpResponseException(response()->json(['custom' => true], 409));
            }
        });
        Route::get('/api/v1/_test/response', fn () => 'unreachable')->middleware('test.responds-early');

        $this->get('/api/v1/_test/response')->assertStatus(409)->assertExactJson(['custom' => true]);
    }

    private function assertErrorBody(string $content): void
    {
        $result = $this->app->make(ContractValidator::class)->validate(json_decode($content, false), 'ApiError');

        $this->assertTrue($result->valid, $content);
    }
}
