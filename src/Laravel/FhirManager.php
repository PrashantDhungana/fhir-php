<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Laravel;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use PrashantDhungana\Fhir\Auth\AccessTokenProvider;
use PrashantDhungana\Fhir\Auth\ClientCredentialsTokenProvider;
use PrashantDhungana\Fhir\Auth\StaticTokenProvider;
use PrashantDhungana\Fhir\Client\FhirClient;
use PrashantDhungana\Fhir\Client\HttpDiscovery;
use Psr\Http\Client\ClientInterface;

/**
 * Builds and caches one FhirClient per configured connection.
 *
 * @mixin FhirClient
 */
final class FhirManager
{
    /** @var array<string, FhirClient> */
    private array $clients = [];

    private ?ClientInterface $httpOverride = null;

    public function __construct(
        private readonly Config $config,
        private readonly CacheFactory $cache,
    ) {}

    public function connection(?string $name = null): FhirClient
    {
        $name ??= $this->getDefaultConnection();

        return $this->clients[$name] ??= $this->make($name);
    }

    public function getDefaultConnection(): string
    {
        return (string) $this->config->get('fhir.default', 'default');
    }

    /**
     * Send every connection's requests (including token requests) through this client.
     * Meant for tests: Fhir::useHttpClient($fake).
     */
    public function useHttpClient(?ClientInterface $http): self
    {
        $this->httpOverride = $http;
        $this->clients = [];

        return $this;
    }

    /**
     * Forget built clients, e.g. after changing config at runtime.
     */
    public function purge(?string $name = null): void
    {
        if ($name === null) {
            $this->clients = [];
        } else {
            unset($this->clients[$name]);
        }
    }

    /**
     * Calls go to the default connection: Fhir::read('Patient', '1').
     *
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->connection()->{$method}(...$arguments);
    }

    private function make(string $name): FhirClient
    {
        $config = $this->config->get("fhir.connections.{$name}");
        if (! is_array($config)) {
            throw new \InvalidArgumentException("FHIR connection [{$name}] is not configured. Add it to config/fhir.php.");
        }

        $baseUrl = $config['base_url'] ?? null;
        if (! is_string($baseUrl) || $baseUrl === '') {
            throw new \InvalidArgumentException("FHIR connection [{$name}] has no base_url.");
        }

        [$http, $requestFactory, $streamFactory] = HttpDiscovery::find($this->httpOverride, [
            'timeout' => (int) ($config['timeout'] ?? 30),
            'connect_timeout' => (int) ($config['connect_timeout'] ?? 10),
            'verify' => $config['verify'] ?? true,
        ]);

        $tokens = $this->tokenProvider($name, (array) ($config['auth'] ?? []), $config, $http, $requestFactory, $streamFactory);

        return new FhirClient(
            $baseUrl,
            $http,
            $requestFactory,
            $streamFactory,
            $tokens,
            (array) ($config['headers'] ?? []),
            (int) ($config['max_retries'] ?? 2),
            (bool) ($config['search_via_post'] ?? false),
        );
    }

    /**
     * @param  array<string, mixed>  $auth
     * @param  array<string, mixed>  $config
     */
    private function tokenProvider(
        string $name,
        array $auth,
        array $config,
        ClientInterface $http,
        \Psr\Http\Message\RequestFactoryInterface $requestFactory,
        \Psr\Http\Message\StreamFactoryInterface $streamFactory,
    ): ?AccessTokenProvider {
        $driver = $auth['driver'] ?? 'client_credentials';

        return match ($driver) {
            'none', null, '' => null,
            'token' => new StaticTokenProvider($this->requireString($auth, 'token', $name)),
            'client_credentials' => new ClientCredentialsTokenProvider(
                http: $http,
                requestFactory: $requestFactory,
                streamFactory: $streamFactory,
                tokenUrl: $this->requireString($auth, 'token_url', $name),
                clientId: $this->requireString($auth, 'client_id', $name),
                clientSecret: $this->requireString($auth, 'client_secret', $name),
                cache: $this->cache->store($config['cache_store'] ?? null),
                scopes: array_values(array_map('strval', (array) ($auth['scopes'] ?? []))),
                useBasicAuth: (bool) ($auth['basic_auth'] ?? false),
                cacheKeyPrefix: 'fhir_token_'.$name.'_',
            ),
            default => throw new \InvalidArgumentException("FHIR connection [{$name}] has an unknown auth driver [{$driver}]. Use client_credentials, token or none."),
        };
    }

    /**
     * @param  array<string, mixed>  $auth
     */
    private function requireString(array $auth, string $key, string $name): string
    {
        $value = $auth[$key] ?? null;
        if (! is_string($value) || $value === '') {
            throw new \InvalidArgumentException("FHIR connection [{$name}] is missing auth.{$key}.");
        }

        return $value;
    }
}
