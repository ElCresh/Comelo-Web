<?php

namespace Tests\Feature;

use Tests\TestCase;

class AssetLinksTest extends TestCase
{
    private const FIRST = 'AB:CD:EF:01:23:45:67:89:AB:CD:EF:01:23:45:67:89:AB:CD:EF:01:23:45:67:89:AB:CD:EF:01:23:45:67:89';

    private const SECOND_RAW = 'abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789';

    public function test_serves_the_asset_links_with_normalized_fingerprints(): void
    {
        config([
            'comelo.android.package' => 'com.example.comelo',
            'comelo.android.sha256' => self::FIRST.', '.self::SECOND_RAW,
        ]);

        $this->get('/.well-known/assetlinks.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([[
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => 'com.example.comelo',
                    'sha256_cert_fingerprints' => [self::FIRST, self::FIRST],
                ],
            ]]);
    }

    public function test_is_not_found_without_fingerprints(): void
    {
        config(['comelo.android.sha256' => '']);

        $this->get('/.well-known/assetlinks.json')->assertNotFound();
    }

    public function test_discards_an_invalid_fingerprint(): void
    {
        $short = implode(':', array_fill(0, 31, 'AB'));

        config(['comelo.android.sha256' => $short.','.self::SECOND_RAW]);

        $this->get('/.well-known/assetlinks.json')
            ->assertOk()
            ->assertJsonPath('0.target.sha256_cert_fingerprints', [self::FIRST]);

        config(['comelo.android.sha256' => $short]);

        $this->get('/.well-known/assetlinks.json')->assertNotFound();
    }

    public function test_is_public_and_sets_no_session_cookie(): void
    {
        config(['comelo.android.sha256' => self::FIRST]);

        $this->get('/.well-known/assetlinks.json')->assertOk()->assertCookieMissing(config('session.cookie'));
    }
}
