<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default connection
    |--------------------------------------------------------------------------
    |
    | Used by the Fhir facade and when FhirClient is injected. Pick another with
    | Fhir::connection('name').
    |
    */

    'default' => env('FHIR_CONNECTION', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Connections
    |--------------------------------------------------------------------------
    |
    | One entry per FHIR server (or per environment of the same server).
    |
    | auth.driver:
    |   client_credentials  OAuth 2.0 client credentials (token cached in Laravel's cache)
    |   token               A fixed bearer token
    |   none                No Authorization header
    |
    | verify: true, false (never in production), or a path to a CA bundle. A CA bundle
    | fixes servers that send an incomplete certificate chain.
    |
    | search_via_post: send searches as POST [type]/_search so search values (names,
    | emails, identifiers) are not written to URLs and access logs.
    |
    */

    'connections' => [

        'default' => [
            'base_url' => env('FHIR_BASE_URL'),

            'auth' => [
                'driver' => env('FHIR_AUTH_DRIVER', 'client_credentials'),
                'token_url' => env('FHIR_TOKEN_URL'),
                'client_id' => env('FHIR_CLIENT_ID'),
                'client_secret' => env('FHIR_CLIENT_SECRET'),
                'scopes' => array_values(array_filter(explode(' ', (string) env('FHIR_SCOPES', '')))),
                'basic_auth' => (bool) env('FHIR_BASIC_AUTH', false),
                'token' => env('FHIR_TOKEN'),
            ],

            'cache_store' => env('FHIR_CACHE_STORE'),
            'timeout' => (int) env('FHIR_TIMEOUT', 30),
            'connect_timeout' => (int) env('FHIR_CONNECT_TIMEOUT', 10),
            'verify' => env('FHIR_VERIFY_SSL', true),
            'max_retries' => (int) env('FHIR_MAX_RETRIES', 2),
            'search_via_post' => (bool) env('FHIR_SEARCH_VIA_POST', false),
            'headers' => [],
        ],

    ],

];
