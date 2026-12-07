<?php

namespace Tests\Unit\Contract;

use App\Domain\Contract\Contract;
use RuntimeException;
use Tests\TestCase;

class ContractTest extends TestCase
{
    private string $cache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = sys_get_temp_dir().'/comelo-contract-test-'.bin2hex(random_bytes(4)).'.php';
    }

    protected function tearDown(): void
    {
        @unlink($this->cache);

        parent::tearDown();
    }

    public function test_document_is_read_and_cached_by_hash(): void
    {
        $document = (new Contract($this->cache))->document();

        $this->assertSame('3.1.0', $document['openapi']);
        $this->assertArrayHasKey('HouseholdCreate', $document['components']['schemas']);

        $cached = require $this->cache;
        $this->assertSame(hash_file('sha256', Contract::path('api/openapi.yaml')), $cached['hash']);
    }

    public function test_stale_cache_is_ignored(): void
    {
        file_put_contents($this->cache, '<?php return '.var_export(['hash' => 'stale', 'json' => '{"openapi":"0"}'], true).';');

        $this->assertSame('3.1.0', (new Contract($this->cache))->document()['openapi']);
    }

    public function test_empty_objects_stay_objects(): void
    {
        $schemas = (new Contract($this->cache))->documentObject()->components->schemas;

        $this->assertIsObject($schemas->HouseholdCreate->properties);
    }

    public function test_missing_file_asks_to_build_the_contract(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Run npm run build');

        Contract::path('api/missing.yaml');
    }
}
