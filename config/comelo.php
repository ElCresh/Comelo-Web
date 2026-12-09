<?php

$version = '0.1.0';

return [

    /*
    |--------------------------------------------------------------------------
    | Version
    |--------------------------------------------------------------------------
    |
    | The version of this Comelo server, reported by the instance endpoint and
    | used in the default Open Food Facts user agent.
    |
    */

    'version' => $version,

    /*
    |--------------------------------------------------------------------------
    | Beta badge
    |--------------------------------------------------------------------------
    |
    | Shows a small "Beta" badge next to the wordmark until the first stable
    | release. Set it to false to remove the badge everywhere.
    |
    */

    'beta' => (bool) env('COMELO_BETA', true),

    /*
    |--------------------------------------------------------------------------
    | Registration
    |--------------------------------------------------------------------------
    |
    | Whether new people can create an account on this instance, and whether
    | they must verify their email address before using it.
    |
    */

    'registration_open' => (bool) env('COMELO_REGISTRATION_OPEN', true),

    'email_verification' => (bool) env('COMELO_EMAIL_VERIFICATION', false),

    /*
    |--------------------------------------------------------------------------
    | Source code
    |--------------------------------------------------------------------------
    |
    | Where the source code of this instance is published (AGPL-3.0 section 13).
    |
    */

    'source_url' => env('COMELO_SOURCE_URL', 'https://github.com/ElCresh/Comelo-Web'),

    /*
    |--------------------------------------------------------------------------
    | Android app
    |--------------------------------------------------------------------------
    |
    | The package name and the SHA-256 fingerprints of the signing certificates
    | (a comma-separated list) of the Android app, published in assetlinks.json
    | so that invitation links open in the app. Without a valid fingerprint
    | the file is not served.
    |
    */

    'android' => [
        'package' => env('COMELO_ANDROID_PACKAGE', 'com.andreacrescentini.comelo'),
        'sha256' => env('COMELO_ANDROID_SHA256', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | The reverse proxies whose X-Forwarded-* headers are trusted, so that the
    | server sees the real client IP, scheme and host: a comma-separated list
    | of addresses or CIDR ranges, or "*" for any. Leave it empty when the
    | server is exposed directly, otherwise anyone could forge those headers.
    |
    */

    'trusted_proxies' => env('TRUSTED_PROXIES'),

    /*
    |--------------------------------------------------------------------------
    | Open Food Facts
    |--------------------------------------------------------------------------
    |
    | The user agent sent to Open Food Facts, which asks every client to
    | identify itself, how many product requests the whole instance sends
    | per minute at most (Open Food Facts allows 15 per IP address), and how
    | many name searches, counted apart (Open Food Facts allows 10).
    |
    */

    'off_user_agent' => env('COMELO_OFF_USER_AGENT', 'Comelo/'.$version.' ('.env('APP_URL', 'http://localhost').')'),

    'off_requests_per_minute' => (int) env('COMELO_OFF_REQUESTS_PER_MINUTE', 15),

    'off_searches_per_minute' => (int) env('COMELO_OFF_SEARCHES_PER_MINUTE', 8),

    // Account and server used to send reviewed products to Open Food Facts.
    // Empty values count as not set; without user and password nothing is sent.
    'off_write' => [
        'user' => env('COMELO_OFF_WRITE_USER') ?: null,
        'password' => env('COMELO_OFF_WRITE_PASSWORD') ?: null,
        'url' => env('COMELO_OFF_WRITE_URL') ?: 'https://world.openfoodfacts.org',
        'basic_auth' => env('COMELO_OFF_WRITE_BASIC_AUTH') ?: null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Open Food Facts daily updates
    |--------------------------------------------------------------------------
    |
    | Whether the cached products are updated every day from the delta files
    | of Open Food Facts (about 150 MiB downloaded a day at most). Needs the
    | scheduler and a queue worker. Turn it off to keep the cache as it is.
    | The timeout is the longest a download of one file may take, in seconds.
    |
    */

    'off_daily_updates' => (bool) env('COMELO_OFF_DAILY_UPDATES', true),

    'off_delta_timeout' => (int) env('COMELO_OFF_DELTA_TIMEOUT', 3600),

];
