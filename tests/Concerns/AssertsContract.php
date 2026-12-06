<?php

namespace Tests\Concerns;

use App\Domain\Contract\Contract;
use App\Domain\Contract\ContractValidator;
use Illuminate\Testing\TestResponse;
use Opis\JsonSchema\JsonPointer;

/**
 * Asserts that a response matches what the API contract documents for an operation.
 */
trait AssertsContract
{
    /**
     * @param  string  $method  HTTP method, e.g. "post".
     * @param  string  $path  Path template of the contract, e.g. "/households/{householdId}/sync".
     */
    protected function assertMatchesContract(TestResponse $response, string $method, string $path): void
    {
        $document = $this->app->make(Contract::class)->document();
        $method = strtolower($method);
        $status = (string) $response->getStatusCode();

        $this->assertArrayHasKey($path, $document['paths'] ?? [], "Path [{$path}] is not in the contract.");
        $this->assertArrayHasKey($method, $document['paths'][$path], "Operation [{$method} {$path}] is not in the contract.");

        $responses = $document['paths'][$path][$method]['responses'] ?? [];
        $this->assertArrayHasKey($status, $responses, "Status {$status} is not documented for [{$method} {$path}]. Body: ".$response->getContent());

        $pointer = JsonPointer::pathToString(['paths', $path, $method, 'responses', $status]);
        $definition = $responses[$status];

        while (isset($definition['$ref'])) {
            $pointer = substr($definition['$ref'], 1);
            $definition = JsonPointer::parse($pointer)->data($document);
            $this->assertIsArray($definition, "Unresolvable reference [{$pointer}] in the contract.");
        }

        if (! isset($definition['content']['application/json']['schema'])) {
            $this->assertSame('', $response->getContent(), "[{$method} {$path}] {$status} documents no body.");

            return;
        }

        $this->assertNotSame('', $response->getContent(), "[{$method} {$path}] {$status} must have a JSON body.");

        $body = json_decode($response->getContent(), false);
        $this->assertSame(JSON_ERROR_NONE, json_last_error(), "[{$method} {$path}] {$status} body is not JSON: ".$response->getContent());

        $result = $this->app->make(ContractValidator::class)
            ->validateAt($body, $pointer.'/content/application~1json/schema');

        $this->assertTrue($result->valid, sprintf(
            "[%s %s] %s body does not match the contract:\n%s\nBody: %s",
            $method,
            $path,
            $status,
            collect($result->errors)->map(fn (array $messages, string $key) => "  {$key}: ".implode(' ', $messages))->implode("\n"),
            $response->getContent(),
        ));
    }
}
