<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Client;

use PrashantDhungana\Fhir\Auth\AccessTokenProvider;
use PrashantDhungana\Fhir\Builder\BundleBuilder;
use PrashantDhungana\Fhir\Bundle;
use PrashantDhungana\Fhir\Exception\ConnectionException;
use PrashantDhungana\Fhir\Exception\FhirException;
use PrashantDhungana\Fhir\Exception\RequestException;
use PrashantDhungana\Fhir\Exception\VersionConflictException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Minimal FHIR R4 REST client on top of any PSR-18 HTTP client.
 *
 * Resources go in and come out as plain decoded-JSON arrays, so it works with any
 * profile or implementation guide without code generation.
 *
 * Things it gets right that are easy to get wrong:
 * - Bundle "next" links are requested byte-for-byte as the server sent them. Re-parsing
 *   and re-encoding the query (which many HTTP wrappers do) breaks opaque paging tokens
 *   such as `_getpages=...`.
 * - The bearer token is only ever sent to the configured server's origin, even if a
 *   Bundle link points somewhere else.
 * - A 401 invalidates the cached token and retries once with a fresh one.
 * - Idempotent requests (and POST _search) are retried on 429/502/503/504 and connection failures.
 * - Versioned updates send If-Match and throw {@see VersionConflictException} instead of
 *   silently overwriting someone else's change.
 * - Errors throw {@see RequestException} with the server's OperationOutcome attached.
 */
final class FhirClient
{
    public const FHIR_JSON = 'application/fhir+json';

    private const FORM = 'application/x-www-form-urlencoded';

    private const RETRYABLE_STATUSES = [429, 502, 503, 504];

    private const IDEMPOTENT_METHODS = ['GET', 'HEAD', 'PUT', 'DELETE'];

    private readonly string $baseUrl;

    /** @var \Closure(int): void */
    private \Closure $sleep;

    /**
     * @param  array<string, string>  $defaultHeaders  Added to every request (e.g. tenant headers)
     * @param  int  $maxRetries  Extra attempts for idempotent requests on transient failures
     * @param  bool  $searchViaPost  Send searches as POST [type]/_search so search values stay out of URLs and access logs
     * @param  (\Closure(int): void)|null  $sleep  Receives milliseconds to wait; for tests
     */
    public function __construct(
        string $baseUrl,
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly ?AccessTokenProvider $tokens = null,
        private readonly array $defaultHeaders = [],
        private readonly int $maxRetries = 2,
        private readonly bool $searchViaPost = false,
        ?\Closure $sleep = null,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->sleep = $sleep ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    /**
     * Build a client with whichever HTTP library is installed (Guzzle, Symfony HttpClient...).
     *
     * @param  array<string, string>  $defaultHeaders
     * @param  array<string, mixed>  $guzzleOptions  e.g. ['timeout' => 30, 'verify' => '/path/to/ca.pem']
     */
    public static function make(
        string $baseUrl,
        ?AccessTokenProvider $tokens = null,
        ?ClientInterface $http = null,
        array $defaultHeaders = [],
        int $maxRetries = 2,
        bool $searchViaPost = false,
        array $guzzleOptions = [],
    ): self {
        [$client, $requestFactory, $streamFactory] = HttpDiscovery::find($http, $guzzleOptions);

        return new self($baseUrl, $client, $requestFactory, $streamFactory, $tokens, $defaultHeaders, $maxRetries, $searchViaPost);
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * GET [base]/[type]/[id]
     *
     * When the server sends an ETag but no meta.versionId, the version is copied into
     * meta.versionId so {@see updateIfUnchanged()} works either way.
     *
     * @return array<string, mixed>
     */
    public function read(string $resourceType, string $id): array
    {
        $response = $this->request('GET', $resourceType.'/'.rawurlencode($id));
        $resource = $this->decode($response);

        if (ETag::versionIdOf($resource) === null) {
            $versionId = ETag::toVersionId($response->getHeaderLine('ETag'));
            if ($versionId !== null) {
                $resource['meta']['versionId'] = $versionId;
            }
        }

        return $resource;
    }

    /**
     * Search [type] — returns one Bundle page.
     *
     * @param  array<string, mixed>  $params  See {@see Query::build()}
     * @param  bool|null  $viaPost  POST [type]/_search instead of GET; defaults to the client's setting
     * @return array<string, mixed>
     */
    public function search(string $resourceType, array $params = [], ?bool $viaPost = null): array
    {
        if ($viaPost ?? $this->searchViaPost) {
            return $this->decode($this->request(
                'POST',
                $resourceType.'/_search',
                [],
                null,
                ['Content-Type' => self::FORM],
                Query::build($params),
            ));
        }

        return $this->send('GET', $resourceType, $params);
    }

    /**
     * Fetch the page a Bundle's "next" link points to, or null on the last page.
     *
     * @param  array<string, mixed>  $bundle
     * @return array<string, mixed>|null
     */
    public function nextPage(array $bundle): ?array
    {
        $next = Bundle::nextUrl($bundle);

        return $next === null ? null : $this->send('GET', $next);
    }

    /**
     * Every Bundle page of a search, following "next" links.
     *
     * @param  array<string, mixed>  $params
     * @return \Generator<int, array<string, mixed>>
     */
    public function pages(string $resourceType, array $params = [], ?int $maxPages = null, ?bool $viaPost = null): \Generator
    {
        $bundle = $this->search($resourceType, $params, $viaPost);
        $seen = [];
        $page = 0;

        while (true) {
            yield $page => $bundle;
            $page++;

            if ($maxPages !== null && $page >= $maxPages) {
                return;
            }

            $next = Bundle::nextUrl($bundle);
            if ($next === null || isset($seen[$next])) {
                // A server returning the same next link twice would loop forever.
                return;
            }
            $seen[$next] = true;

            $bundle = $this->send('GET', $next);
        }
    }

    /**
     * Every matching resource across all pages (included resources are skipped).
     *
     * @param  array<string, mixed>  $params
     * @return \Generator<int, array<string, mixed>>
     */
    public function searchAll(string $resourceType, array $params = [], ?int $maxPages = null, ?bool $viaPost = null): \Generator
    {
        foreach ($this->pages($resourceType, $params, $maxPages, $viaPost) as $bundle) {
            foreach (Bundle::matches($bundle) as $resource) {
                yield $resource;
            }
        }
    }

    /**
     * POST [base]/[type]
     *
     * Returns the created resource. When the server answers without a body
     * (Prefer: return=minimal), the id is taken from the Location header.
     *
     * @param  string|null  $ifNoneExist  Conditional create: a search such as "identifier=http://x|123".
     *                                    If it matches one resource the server returns it instead of creating a duplicate.
     * @param  array<string, mixed>  $resource
     * @return array<string, mixed>
     */
    public function create(array $resource, ?string $ifNoneExist = null): array
    {
        $resourceType = $this->requireResourceType($resource);
        unset($resource['id']);

        $headers = ['Prefer' => 'return=representation'];
        if ($ifNoneExist !== null) {
            $headers['If-None-Exist'] = $ifNoneExist;
        }

        $response = $this->request('POST', $resourceType, [], $resource, $headers);
        $body = $this->decode($response);

        if ($body !== []) {
            return $body;
        }

        $id = $this->idFromLocation($response->getHeaderLine('Location'), $resourceType);

        return array_filter(['resourceType' => $resourceType, 'id' => $id], static fn ($v) => $v !== null);
    }

    /**
     * PUT [base]/[type]/[id]
     *
     * @param  array<string, mixed>  $resource  Full resource; FHIR update replaces it
     * @param  string|null  $id  Defaults to $resource['id']
     * @param  string|null  $ifMatch  A versionId ("3") or ETag (W/"3"). The server rejects the update
     *                                with {@see VersionConflictException} if the resource changed since.
     * @return array<string, mixed>
     */
    public function update(array $resource, ?string $id = null, ?string $ifMatch = null): array
    {
        $resourceType = $this->requireResourceType($resource);
        $id ??= isset($resource['id']) ? (string) $resource['id'] : null;

        if ($id === null || $id === '') {
            throw new \InvalidArgumentException('update() needs an id, either as an argument or in $resource["id"].');
        }

        // FHIR requires the id in the body to match the URL.
        $resource['id'] = $id;

        $headers = ['Prefer' => 'return=representation'];
        if ($ifMatch !== null) {
            $headers['If-Match'] = ETag::normalise($ifMatch);
        }

        $response = $this->request('PUT', $resourceType.'/'.rawurlencode($id), [], $resource, $headers);
        $body = $this->decode($response);

        return $body !== [] ? $body : $resource;
    }

    /**
     * Update only if nobody changed the resource since you read it, using its meta.versionId.
     *
     * @param  array<string, mixed>  $resource  A resource as returned by read()/search()
     * @return array<string, mixed>
     *
     * @throws VersionConflictException when it changed on the server
     * @throws \InvalidArgumentException when the resource has no meta.versionId
     */
    public function updateIfUnchanged(array $resource, ?string $id = null): array
    {
        $versionId = ETag::versionIdOf($resource);
        if ($versionId === null) {
            throw new \InvalidArgumentException('updateIfUnchanged() needs meta.versionId. Read the resource first, or use update() if the server does not version resources.');
        }

        return $this->update($resource, $id, $versionId);
    }

    /**
     * Read, change and save a resource without losing concurrent edits.
     *
     *     $fhir->modify('Appointment', $id, function (array $appointment) {
     *         $appointment['status'] = 'cancelled';
     *         return $appointment;
     *     });
     *
     * If the resource changes between the read and the write, the server rejects the write,
     * and the resource is read again and `$change` re-applied, up to `$maxAttempts` times.
     * `$change` may run more than once, so keep it free of side effects. Returning the
     * resource unchanged skips the write.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     * @return array<string, mixed> The saved resource
     *
     * @throws VersionConflictException after $maxAttempts conflicts in a row
     * @throws FhirException when the server does not return a version to check against
     */
    public function modify(string $resourceType, string $id, callable $change, int $maxAttempts = 3): array
    {
        $attempt = 0;

        while (true) {
            $attempt++;
            $current = $this->read($resourceType, $id);
            $versionId = ETag::versionIdOf($current);

            if ($versionId === null) {
                throw new FhirException("{$resourceType}/{$id} has no version (meta.versionId or ETag), so a safe update is not possible. Use update() if overwriting is acceptable.");
            }

            $changed = $change($current);
            if (! is_array($changed)) {
                throw new \UnexpectedValueException('The modify() callback must return the resource array.');
            }

            if ($changed == $current) {
                return $current;
            }

            try {
                return $this->update($changed, $id, $versionId);
            } catch (VersionConflictException $e) {
                if ($attempt >= $maxAttempts) {
                    throw $e;
                }
            }
        }
    }

    /**
     * DELETE [base]/[type]/[id]
     *
     * @param  string|null  $ifMatch  Only delete this version (versionId or ETag)
     */
    public function delete(string $resourceType, string $id, ?string $ifMatch = null): void
    {
        $headers = $ifMatch === null ? [] : ['If-Match' => ETag::normalise($ifMatch)];

        $this->request('DELETE', $resourceType.'/'.rawurlencode($id), [], null, $headers);
    }

    /**
     * Submit a transaction or batch Bundle to [base].
     *
     * A transaction is all-or-nothing: if any entry fails the server rejects the whole Bundle
     * and this throws {@see RequestException}. A batch processes entries independently; check
     * each one on the returned {@see BundleResponse}.
     *
     * @param  BundleBuilder|array<string, mixed>  $bundle
     */
    public function submit(BundleBuilder|array $bundle): BundleResponse
    {
        $request = $bundle instanceof BundleBuilder ? $bundle->toArray() : $bundle;

        $type = $request['type'] ?? null;
        if (($request['resourceType'] ?? null) !== 'Bundle' || ! in_array($type, ['transaction', 'batch'], true)) {
            throw new \InvalidArgumentException('submit() expects a Bundle of type "transaction" or "batch".');
        }

        return new BundleResponse($request, $this->send('POST', '', [], $request));
    }

    /**
     * Call a FHIR operation, e.g. `operation('Slot/$find')` or `operation('Patient/123/$everything')`.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body  Usually a Parameters resource for POST
     * @return array<string, mixed>
     */
    public function operation(string $path, array $query = [], string $method = 'GET', ?array $body = null): array
    {
        return $this->send($method, $path, $query, $body);
    }

    /**
     * `$binary-access-read` — download the binary behind an attachment element.
     */
    public function binaryAccessRead(string $resourceType, string $id, string $path): BinaryContent
    {
        $response = $this->request(
            'GET',
            $resourceType.'/'.rawurlencode($id).'/$binary-access-read',
            ['path' => $path],
            null,
            ['Accept' => '*/*'],
        );

        $contentType = trim(explode(';', $response->getHeaderLine('Content-Type'), 2)[0]);

        return new BinaryContent((string) $response->getBody(), $contentType !== '' ? $contentType : 'application/octet-stream');
    }

    /**
     * `$binary-access-write` — upload raw bytes into an attachment element.
     *
     * @return array<string, mixed> The server's response body, often the updated resource (may be empty)
     */
    public function binaryAccessWrite(string $resourceType, string $id, string $path, string $content, string $contentType): array
    {
        $response = $this->request(
            'POST',
            $resourceType.'/'.rawurlencode($id).'/$binary-access-write',
            ['path' => $path],
            null,
            ['Content-Type' => $contentType],
            $content,
        );

        return $this->decode($response);
    }

    /**
     * Send a request and decode the JSON body.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $json
     * @return array<string, mixed>
     */
    public function send(string $method, string $pathOrUrl, array $query = [], ?array $json = null): array
    {
        return $this->decode($this->request($method, $pathOrUrl, $query, $json));
    }

    /**
     * Low-level request. `$pathOrUrl` is relative to the base URL (an empty string is the base
     * itself), or an absolute URL (e.g. a Bundle link) that is sent exactly as given.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $json
     * @param  array<string, string>  $headers
     */
    public function request(
        string $method,
        string $pathOrUrl,
        array $query = [],
        ?array $json = null,
        array $headers = [],
        ?string $rawBody = null,
    ): ResponseInterface {
        $method = strtoupper($method);
        $url = Query::append($this->resolveUrl($pathOrUrl), Query::build($query));
        $retryable = $this->isRetryable($method, $url);

        $body = $rawBody;
        if ($json !== null) {
            $body = json_encode($json, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $headers += ['Content-Type' => self::FHIR_JSON];
        }

        $attempt = 0;
        $refreshedToken = false;

        while (true) {
            $request = $this->buildRequest($method, $url, $headers, $body);

            try {
                $response = $this->http->sendRequest($request);
            } catch (ClientExceptionInterface $e) {
                if ($retryable && $attempt < $this->maxRetries) {
                    $this->backoff($attempt++);

                    continue;
                }

                throw new ConnectionException("Could not reach FHIR server for {$method} {$this->pathForMessages($url)}: {$e->getMessage()}", 0, $e);
            }

            $status = $response->getStatusCode();

            if ($status === 401 && $this->tokens !== null && ! $refreshedToken) {
                $this->tokens->invalidate();
                $refreshedToken = true;

                continue;
            }

            if (in_array($status, self::RETRYABLE_STATUSES, true) && $retryable && $attempt < $this->maxRetries) {
                $this->backoff($attempt++, $response);

                continue;
            }

            if ($status >= 200 && $status < 300) {
                return $response;
            }

            $responseBody = (string) $response->getBody();
            $isVersionConflict = $status === 412 || ($status === 409 && $request->hasHeader('If-Match'));
            $exceptionClass = $isVersionConflict ? VersionConflictException::class : RequestException::class;

            throw new $exceptionClass(
                $method,
                $this->pathForMessages($url),
                $status,
                $this->operationOutcomeFrom($responseBody),
                $responseBody,
            );
        }
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function buildRequest(string $method, string $url, array $headers, ?string $body): RequestInterface
    {
        $request = $this->requestFactory->createRequest($method, $url)
            ->withHeader('Accept', self::FHIR_JSON);

        // Per-request headers win over defaults.
        foreach (array_merge($this->defaultHeaders, $headers) as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        if ($this->tokens !== null && $this->isSameOrigin($url)) {
            $request = $request->withHeader('Authorization', 'Bearer '.$this->tokens->getAccessToken());
        }

        if ($body !== null) {
            $request = $request->withBody($this->streamFactory->createStream($body));
        }

        return $request;
    }

    private function resolveUrl(string $pathOrUrl): string
    {
        if (preg_match('#^https?://#i', $pathOrUrl) === 1) {
            if (! $this->isSameOrigin($pathOrUrl)) {
                throw new FhirException('Refusing to request a URL outside the configured FHIR server: '.$this->originOf($pathOrUrl));
            }

            return $pathOrUrl;
        }

        $path = ltrim($pathOrUrl, '/');

        return $path === '' ? $this->baseUrl : $this->baseUrl.'/'.$path;
    }

    /**
     * GET/HEAD/PUT/DELETE are idempotent; POST [type]/_search is a read, so it is safe to retry too.
     */
    private function isRetryable(string $method, string $url): bool
    {
        if (in_array($method, self::IDEMPOTENT_METHODS, true)) {
            return true;
        }

        return $method === 'POST' && str_ends_with((string) parse_url($url, PHP_URL_PATH), '/_search');
    }

    private function isSameOrigin(string $url): bool
    {
        return strcasecmp($this->originOf($url), $this->originOf($this->baseUrl)) === 0;
    }

    private function originOf(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        return $scheme.'://'.strtolower($parts['host']).':'.$port;
    }

    private function backoff(int $attempt, ?ResponseInterface $response = null): void
    {
        $retryAfter = $response?->getHeaderLine('Retry-After') ?? '';
        $ms = ctype_digit($retryAfter)
            ? min((int) $retryAfter, 30) * 1000
            : 200 * (2 ** $attempt);

        ($this->sleep)($ms);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $body = trim((string) $response->getBody());
        if ($body === '') {
            return [];
        }

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new FhirException('FHIR server returned a body that is not valid JSON.', 0, $e);
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function operationOutcomeFrom(string $body): ?array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) && ($decoded['resourceType'] ?? null) === 'OperationOutcome' ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $resource
     */
    private function requireResourceType(array $resource): string
    {
        $type = $resource['resourceType'] ?? null;
        if (! is_string($type) || $type === '') {
            throw new \InvalidArgumentException('Resource is missing "resourceType".');
        }

        return $type;
    }

    private function idFromLocation(string $location, string $resourceType): ?string
    {
        if ($location === '') {
            return null;
        }

        $path = parse_url($location, PHP_URL_PATH) ?: $location;

        return preg_match('#(?:^|/)'.preg_quote($resourceType, '#').'/([^/]+)#', $path, $m) === 1
            ? rawurldecode($m[1])
            : null;
    }

    /**
     * Path without the query string: search values (names, emails, identifiers) stay out of
     * exception messages and therefore out of logs.
     */
    private function pathForMessages(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }
}
