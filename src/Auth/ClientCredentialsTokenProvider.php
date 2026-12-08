<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Auth;

use PrashantDhungana\Fhir\Client\HttpDiscovery;
use PrashantDhungana\Fhir\Exception\AuthenticationException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * OAuth 2.0 client credentials grant (RFC 6749 section 4.4) with token caching.
 *
 * - The token is kept in memory and, when a PSR-16 cache is given, shared across processes.
 * - It is refreshed {@see $expiryMarginSeconds} before the server says it expires.
 * - The cache key is derived from the token URL and client id, so sandbox and production
 *   (or two tenants) never share a token.
 * - The client secret is never put in exception messages, and is hidden from var_dump
 *   and stack traces.
 */
final class ClientCredentialsTokenProvider implements AccessTokenProvider
{
    private ?string $token = null;

    private ?int $expiresAt = null;

    /** @var \Closure(): int */
    private \Closure $clock;

    /**
     * @param  list<string>  $scopes
     * @param  bool  $useBasicAuth  Send credentials as HTTP Basic (client_secret_basic) instead of in the form body (client_secret_post)
     * @param  (\Closure(): int)|null  $clock  Returns the current Unix time; for tests
     */
    public function __construct(
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly string $tokenUrl,
        private readonly string $clientId,
        #[\SensitiveParameter] private readonly string $clientSecret,
        private readonly ?CacheInterface $cache = null,
        private readonly array $scopes = [],
        private readonly int $expiryMarginSeconds = 300,
        private readonly bool $useBasicAuth = false,
        private readonly string $cacheKeyPrefix = 'fhir_token_',
        ?\Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * Build a provider with whichever HTTP library is installed (Guzzle, Symfony HttpClient...).
     *
     * @param  list<string>  $scopes
     */
    public static function make(
        string $tokenUrl,
        string $clientId,
        #[\SensitiveParameter] string $clientSecret,
        ?CacheInterface $cache = null,
        array $scopes = [],
        bool $useBasicAuth = false,
        ?ClientInterface $http = null,
    ): self {
        [$client, $requestFactory, $streamFactory] = HttpDiscovery::find($http);

        return new self($client, $requestFactory, $streamFactory, $tokenUrl, $clientId, $clientSecret, $cache, $scopes, useBasicAuth: $useBasicAuth);
    }

    public function getAccessToken(): string
    {
        $now = ($this->clock)();

        if ($this->token !== null && $this->expiresAt !== null && $now < $this->expiresAt) {
            return $this->token;
        }

        $cached = $this->cache?->get($this->cacheKey());
        if (is_array($cached) && is_string($cached['token'] ?? null) && is_int($cached['expires_at'] ?? null) && $now < $cached['expires_at']) {
            $this->token = $cached['token'];
            $this->expiresAt = $cached['expires_at'];

            return $this->token;
        }

        return $this->requestNewToken($now);
    }

    public function invalidate(): void
    {
        $this->token = null;
        $this->expiresAt = null;
        $this->cache?->delete($this->cacheKey());
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'tokenUrl' => $this->tokenUrl,
            'clientId' => $this->clientId,
            'clientSecret' => '[redacted]',
            'scopes' => $this->scopes,
            'hasToken' => $this->token !== null,
        ];
    }

    private function requestNewToken(int $now): string
    {
        $form = ['grant_type' => 'client_credentials'];
        if ($this->scopes !== []) {
            $form['scope'] = implode(' ', $this->scopes);
        }

        $request = $this->requestFactory->createRequest('POST', $this->tokenUrl)
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withHeader('Accept', 'application/json');

        if ($this->useBasicAuth) {
            $request = $request->withHeader(
                'Authorization',
                // RFC 6749 section 2.3.1: form-urlencode id and secret before base64.
                'Basic '.base64_encode(urlencode($this->clientId).':'.urlencode($this->clientSecret)),
            );
        } else {
            $form['client_id'] = $this->clientId;
            $form['client_secret'] = $this->clientSecret;
        }

        $request = $request->withBody($this->streamFactory->createStream(http_build_query($form, '', '&', PHP_QUERY_RFC1738)));

        try {
            $response = $this->http->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new AuthenticationException('Could not reach the token endpoint: '.$e->getMessage(), null, $e);
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new AuthenticationException("Token request failed with HTTP {$status}.", $status);
        }

        try {
            $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new AuthenticationException('Token endpoint returned invalid JSON.', $status, $e);
        }

        $token = is_array($data) ? ($data['access_token'] ?? null) : null;
        if (! is_string($token) || $token === '') {
            throw new AuthenticationException('Token response did not contain an access_token.', $status);
        }

        $expiresIn = is_numeric($data['expires_in'] ?? null) ? (int) $data['expires_in'] : 3600;
        $lifetime = $expiresIn > $this->expiryMarginSeconds * 2
            ? $expiresIn - $this->expiryMarginSeconds
            : intdiv(max($expiresIn, 0), 2);

        $this->token = $token;
        $this->expiresAt = $now + $lifetime;

        if ($lifetime > 0) {
            $this->cache?->set($this->cacheKey(), ['token' => $token, 'expires_at' => $this->expiresAt], $lifetime);
        }

        return $token;
    }

    private function cacheKey(): string
    {
        return $this->cacheKeyPrefix.sha1($this->tokenUrl.'|'.$this->clientId);
    }
}
