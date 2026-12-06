<?php

namespace Tests\Feature\Contract;

use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class ContractRequestTest extends TestCase
{
    use AssertsContract;

    protected function setUp(): void
    {
        parent::setUp();

        // Minimal stand-in for the locale middleware: picks the locale from Accept-Language.
        Event::listen(RouteMatched::class, function (RouteMatched $event): void {
            App::setLocale($event->request->getPreferredLanguage(['en', 'it']) ?? 'en');
        });

        Route::post('/_test/contract/households', fn (HouseholdCreateTestRequest $request) => response()->json([
            'name' => $request->json('name'),
        ], 201));
    }

    public function test_empty_body_fails_with_laravel_validation_format(): void
    {
        $response = $this->postJson('/_test/contract/households', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
        $this->assertNotEmpty($response->json('message'));
        $this->assertMatchesContract($response, 'post', '/households');
    }

    public function test_missing_body_is_an_empty_object(): void
    {
        $response = $this->call('POST', '/_test/contract/households', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_every_error_is_reported_by_field(): void
    {
        $response = $this->postJson('/_test/contract/households', [
            'name' => str_repeat('a', 101),
            'colour' => 'red',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['name', 'colour']);
        $this->assertSame('The name field must not be greater than 100 characters.', $response->json('errors.name.0'));
    }

    public function test_valid_body_passes(): void
    {
        $this->postJson('/_test/contract/households', ['name' => 'Holiday house'])
            ->assertCreated()
            ->assertJson(['name' => 'Holiday house']);
    }

    public function test_messages_follow_the_locale(): void
    {
        $english = $this->postJson('/_test/contract/households', [], ['Accept-Language' => 'en']);
        $italian = $this->postJson('/_test/contract/households', [], ['Accept-Language' => 'it']);

        $this->assertSame('The name field is required.', $english->json('errors.name.0'));
        $this->assertSame('Il campo name è obbligatorio.', $italian->json('errors.name.0'));
        $this->assertSame('Il campo name è obbligatorio.', $italian->json('message'));
    }

    public function test_contract_assertion_fails_on_a_body_outside_the_contract(): void
    {
        $response = $this->postJson('/_test/contract/households', ['name' => 'Holiday house']);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageMatches('/body does not match the contract:.*  id: /s');

        // HouseholdSummary requires id, role, notifications_muted and member_count.
        $this->assertMatchesContract($response, 'post', '/households');
    }

    public function test_contract_assertion_fails_on_an_undocumented_status(): void
    {
        $response = $this->postJson('/_test/contract/households', ['name' => 'Holiday house']);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageMatches('/Status 201 is not documented/');

        $this->assertMatchesContract($response, 'get', '/instance');
    }
}
