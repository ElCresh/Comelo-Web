<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/client', fn (Request $request) => $request->ip().'|'.$request->getScheme().'|'.$request->getHost());
    }

    private function viaProxy(string $remoteAddress): string
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $remoteAddress])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.7',
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Host' => 'proxy.example',
            ])
            ->get('/_test/client')
            ->assertOk()
            ->getContent();
    }

    public function test_forwarded_headers_are_ignored_by_default(): void
    {
        config(['comelo.trusted_proxies' => null]);

        $this->assertSame('127.0.0.1|http|localhost', $this->viaProxy('127.0.0.1'));
    }

    public function test_forwarded_headers_from_a_listed_proxy_are_used(): void
    {
        config(['comelo.trusted_proxies' => '10.0.0.5, 127.0.0.1']);

        $this->assertSame('203.0.113.7|https|proxy.example', $this->viaProxy('127.0.0.1'));
    }

    public function test_forwarded_headers_from_an_unlisted_address_are_ignored(): void
    {
        config(['comelo.trusted_proxies' => '10.0.0.5']);

        $this->assertSame('127.0.0.1|http|localhost', $this->viaProxy('127.0.0.1'));
    }

    public function test_a_star_trusts_any_proxy(): void
    {
        config(['comelo.trusted_proxies' => '*']);

        $this->assertSame('203.0.113.7|https|proxy.example', $this->viaProxy('192.0.2.44'));
    }
}
