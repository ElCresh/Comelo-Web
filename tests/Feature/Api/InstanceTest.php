<?php

namespace Tests\Feature\Api;

use Tests\Concerns\AssertsContract;
use Tests\TestCase;

class InstanceTest extends TestCase
{
    use AssertsContract;

    public function test_instance_reports_configuration(): void
    {
        config([
            'comelo.registration_open' => false,
            'comelo.source_url' => 'https://example.org/comelo-fork',
        ]);

        $response = $this->getJson('/api/v1/instance');

        $response->assertOk()->assertExactJson([
            'registration_open' => false,
            'version' => '0.1.0',
            'source_url' => 'https://example.org/comelo-fork',
        ]);
        $this->assertMatchesContract($response, 'get', '/instance');
    }
}
