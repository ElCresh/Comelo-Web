<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class AssetLinksController extends Controller
{
    /**
     * The Digital Asset Links statement that lets the Android app verify its App Links.
     */
    public function __invoke(): JsonResponse
    {
        $fingerprints = $this->fingerprints(config('comelo.android.sha256'));

        abort_if($fingerprints === [], 404);

        return response()->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => config('comelo.android.package'),
                'sha256_cert_fingerprints' => $fingerprints,
            ],
        ]]);
    }

    /**
     * Normalizes a comma-separated list to upper case hex pairs joined by colons,
     * dropping every value that is not a 32 byte SHA-256 fingerprint.
     *
     * @return list<string>
     */
    private function fingerprints(mixed $configured): array
    {
        $values = is_array($configured) ? $configured : explode(',', (string) $configured);
        $normalized = [];

        foreach ($values as $value) {
            $hex = strtoupper(str_replace(':', '', trim((string) $value)));

            if (preg_match('/^[0-9A-F]{64}$/', $hex) === 1) {
                $normalized[] = implode(':', str_split($hex, 2));
            }
        }

        return $normalized;
    }
}
