<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Support;

use GuzzleHttp\Psr7\HttpFactory;
use PrashantDhungana\Fhir\Auth\StaticTokenProvider;
use PrashantDhungana\Fhir\Client\FhirClient;

trait MakesClient
{
    protected const BASE = 'https://fhir.example.org/r4';

    protected FakeHttpClient $http;

    protected function makeClient(bool $searchViaPost = false): FhirClient
    {
        $this->http ??= new FakeHttpClient();
        $factory = new HttpFactory();

        return new FhirClient(
            self::BASE,
            $this->http,
            $factory,
            $factory,
            new StaticTokenProvider('token'),
            searchViaPost: $searchViaPost,
            sleep: static function (int $ms): void {},
        );
    }
}
