<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Trusts the forwarded headers only from the proxies listed in comelo.trusted_proxies
 * (TRUSTED_PROXIES): a comma-separated list of addresses or ranges, or "*" for any.
 * Empty means no proxy, so a server exposed directly ignores forged headers.
 */
class TrustProxies extends Middleware
{
    protected function proxies(): array|string|null
    {
        $value = trim((string) config('comelo.trusted_proxies'));

        if ($value === '') {
            return null;
        }

        if ($value === '*' || $value === '**') {
            return $value;
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
