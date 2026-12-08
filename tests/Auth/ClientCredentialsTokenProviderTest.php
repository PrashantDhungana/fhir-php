<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Auth;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\TestCase;
use PrashantDhungana\Fhir\Auth\ClientCredentialsTokenProvider;
use PrashantDhungana\Fhir\Exception\AuthenticationException;
use PrashantDhungana\Fhir\Tests\Support\ArrayCache;
use PrashantDhungana\Fhir\Tests\Support\FakeHttpClient;

final class ClientCredentialsTokenProviderTest extends TestCase
{
    private const SECRET = 's3cr3t-value';

    private int $now = 1_000_000;

    public function test_requests_token_with_form_credentials(): void
    {
        $http = (new FakeHttpClient())->queueJson(['access_token' => 'tok-1', 'expires_in' => 3600]);

        $token = $this->provider($http, scopes: ['system/*.read'])->getAccessToken();

        $this->assertSame('tok-1', $token);
        $request = $http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        parse_str((string) $request->getBody(), $form);
        $this->assertSame([
            'grant_type' => 'client_credentials',
            'scope' => 'system/*.read',
            'client_id' => 'my-client',
            'client_secret' => self::SECRET,
        ], $form);
    }

    public function test_basic_auth_keeps_credentials_out_of_body(): void
    {
        $http = (new FakeHttpClient())->queueJson(['access_token' => 'tok-1']);

        $this->provider($http, useBasicAuth: true)->getAccessToken();

        $request = $http->lastRequest();
        $this->assertSame('Basic '.base64_encode('my-client:'.self::SECRET), $request->getHeaderLine('Authorization'));
        $this->assertStringNotContainsString(self::SECRET, (string) $request->getBody());
    }

    public function test_reuses_token_until_margin_before_expiry(): void
    {
        $http = (new FakeHttpClient())
            ->queueJson(['access_token' => 'tok-1', 'expires_in' => 3600])
            ->queueJson(['access_token' => 'tok-2', 'expires_in' => 3600]);
        $provider = $this->provider($http);

        $this->assertSame('tok-1', $provider->getAccessToken());
        $this->now += 3299;
        $this->assertSame('tok-1', $provider->getAccessToken());
        $this->now += 1; // 3300s = 3600 - 300 margin
        $this->assertSame('tok-2', $provider->getAccessToken());
        $this->assertCount(2, $http->requests);
    }

    public function test_short_lived_tokens_are_cached_for_half_their_life(): void
    {
        $cache = new ArrayCache();
        $http = (new FakeHttpClient())->queueJson(['access_token' => 'tok-1', 'expires_in' => 300]);

        $this->provider($http, cache: $cache)->getAccessToken();

        $this->assertSame([150], array_values($cache->ttls));
    }

    public function test_shares_token_through_cache_between_instances(): void
    {
        $cache = new ArrayCache();
        $first = (new FakeHttpClient())->queueJson(['access_token' => 'tok-1', 'expires_in' => 3600]);
        $second = new FakeHttpClient();

        $this->provider($first, cache: $cache)->getAccessToken();
        $token = $this->provider($second, cache: $cache)->getAccessToken();

        $this->assertSame('tok-1', $token);
        $this->assertCount(0, $second->requests);
    }

    public function test_cache_key_differs_per_token_url(): void
    {
        $cache = new ArrayCache();
        $http = (new FakeHttpClient())
            ->queueJson(['access_token' => 'sandbox'])
            ->queueJson(['access_token' => 'production']);

        $this->provider($http, cache: $cache, tokenUrl: 'https://auth.sandbox.example/token')->getAccessToken();
        $token = $this->provider($http, cache: $cache, tokenUrl: 'https://auth.example/token')->getAccessToken();

        $this->assertSame('production', $token);
        $this->assertCount(2, $cache->items);
    }

    public function test_invalidate_forces_a_new_token(): void
    {
        $cache = new ArrayCache();
        $http = (new FakeHttpClient())
            ->queueJson(['access_token' => 'tok-1'])
            ->queueJson(['access_token' => 'tok-2']);
        $provider = $this->provider($http, cache: $cache);

        $provider->getAccessToken();
        $provider->invalidate();

        $this->assertSame([], $cache->items);
        $this->assertSame('tok-2', $provider->getAccessToken());
    }

    public function test_http_error_never_leaks_the_secret(): void
    {
        $http = (new FakeHttpClient())->queueJson(['error' => 'invalid_client'], 401);

        try {
            $this->provider($http)->getAccessToken();
            $this->fail('Expected AuthenticationException');
        } catch (AuthenticationException $e) {
            $this->assertSame(401, $e->statusCode);
            $this->assertStringNotContainsString(self::SECRET, $e->getMessage());
        }
    }

    public function test_missing_access_token_throws(): void
    {
        $http = (new FakeHttpClient())->queueJson(['token_type' => 'bearer']);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('did not contain an access_token');

        $this->provider($http)->getAccessToken();
    }

    public function test_connection_failure_is_wrapped(): void
    {
        $http = (new FakeHttpClient())->queue(new ConnectException('timed out', new Request('POST', 'https://auth.example/token')));

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Could not reach the token endpoint');

        $this->provider($http)->getAccessToken();
    }

    public function test_debug_output_redacts_secret(): void
    {
        $dump = print_r($this->provider(new FakeHttpClient()), true);

        $this->assertStringNotContainsString(self::SECRET, $dump);
        $this->assertStringContainsString('[redacted]', $dump);
    }

    /**
     * @param  list<string>  $scopes
     */
    private function provider(
        FakeHttpClient $http,
        ?ArrayCache $cache = null,
        array $scopes = [],
        bool $useBasicAuth = false,
        string $tokenUrl = 'https://auth.example/token',
    ): ClientCredentialsTokenProvider {
        $factory = new HttpFactory();

        return new ClientCredentialsTokenProvider(
            http: $http,
            requestFactory: $factory,
            streamFactory: $factory,
            tokenUrl: $tokenUrl,
            clientId: 'my-client',
            clientSecret: self::SECRET,
            cache: $cache,
            scopes: $scopes,
            useBasicAuth: $useBasicAuth,
            clock: fn (): int => $this->now,
        );
    }
}
