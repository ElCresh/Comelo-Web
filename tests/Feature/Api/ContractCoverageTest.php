<?php

namespace Tests\Feature\Api;

use App\Domain\Contract\Contract;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The registered /api/v1 routes and the operations of the contract are the same set.
 */
class ContractCoverageTest extends TestCase
{
    private const METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /**
     * Routes under api/v1 that are intentionally not in the contract, as "METHOD uri" => reason.
     * Empty on purpose: every API route must be documented.
     *
     * @var array<string, string>
     */
    private const EXCLUDED_ROUTES = [];

    private function normalize(string $path): string
    {
        return preg_replace('/\{\w+\??\}/', '{}', '/'.trim($path, '/'));
    }

    /**
     * @return list<string> "METHOD /path" entries of the contract.
     */
    private function contractOperations(): array
    {
        $operations = [];

        foreach ($this->app->make(Contract::class)->document()['paths'] as $path => $item) {
            foreach (self::METHODS as $method) {
                if (isset($item[$method])) {
                    $operations[] = strtoupper($method).' '.$this->normalize($path);
                }
            }
        }

        sort($operations);

        return $operations;
    }

    /**
     * @return list<string> "METHOD /path" entries of the registered API routes, without the base prefix.
     */
    private function routeOperations(): array
    {
        $operations = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue; // Laravel adds HEAD to every GET route.
                }

                $operation = $method.' '.$this->normalize(substr($route->uri(), strlen('api/v1')));

                if (! array_key_exists($method.' '.$route->uri(), self::EXCLUDED_ROUTES)) {
                    $operations[] = $operation;
                }
            }
        }

        sort($operations);

        return $operations;
    }

    public function test_every_operation_of_the_contract_has_a_route(): void
    {
        $contract = $this->contractOperations();
        $this->assertNotEmpty($contract);

        $this->assertSame([], array_values(array_diff($contract, $this->routeOperations())), 'Contract operations without a route.');
    }

    public function test_every_route_is_in_the_contract(): void
    {
        $routes = $this->routeOperations();
        $this->assertNotEmpty($routes);

        $this->assertSame([], array_values(array_diff($routes, $this->contractOperations())), 'API routes outside the contract.');
    }
}
