<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Client;

use PrashantDhungana\Fhir\Exception\FhirException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Finds an installed PSR-18 client and PSR-17 factories so callers don't have to wire them.
 * Supports Guzzle 7, Symfony HttpClient and nyholm/psr7, without depending on any of them.
 *
 * @internal
 */
final class HttpDiscovery
{
    /**
     * @param  array<string, mixed>  $guzzleOptions  Used only when a Guzzle client is created
     * @return array{0: ClientInterface, 1: RequestFactoryInterface, 2: StreamFactoryInterface}
     */
    public static function find(?ClientInterface $http = null, array $guzzleOptions = []): array
    {
        $factory = self::factory($http);

        return [$http ?? self::client($guzzleOptions), $factory, $factory];
    }

    private static function factory(?ClientInterface $http): RequestFactoryInterface&StreamFactoryInterface
    {
        if ($http instanceof RequestFactoryInterface && $http instanceof StreamFactoryInterface) {
            return $http; // e.g. Symfony's Psr18Client is also a factory
        }

        if (class_exists(\GuzzleHttp\Psr7\HttpFactory::class)) {
            return new \GuzzleHttp\Psr7\HttpFactory();
        }

        if (class_exists(\Nyholm\Psr7\Factory\Psr17Factory::class)) {
            return new \Nyholm\Psr7\Factory\Psr17Factory();
        }

        if (class_exists(\Symfony\Component\HttpClient\Psr18Client::class)) {
            return new \Symfony\Component\HttpClient\Psr18Client();
        }

        throw new FhirException('No PSR-17 HTTP factory found. Run "composer require guzzlehttp/guzzle", or pass factories to the FhirClient constructor.');
    }

    /**
     * @param  array<string, mixed>  $guzzleOptions
     */
    private static function client(array $guzzleOptions): ClientInterface
    {
        if (class_exists(\GuzzleHttp\Client::class)) {
            return new \GuzzleHttp\Client($guzzleOptions + ['timeout' => 30, 'connect_timeout' => 10]);
        }

        if (class_exists(\Symfony\Component\HttpClient\Psr18Client::class)) {
            return new \Symfony\Component\HttpClient\Psr18Client();
        }

        throw new FhirException('No PSR-18 HTTP client found. Run "composer require guzzlehttp/guzzle", or pass a client to FhirClient::make().');
    }
}
