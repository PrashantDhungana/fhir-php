<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Client;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use PrashantDhungana\Fhir\Auth\AccessTokenProvider;
use PrashantDhungana\Fhir\Client\FhirClient;
use PrashantDhungana\Fhir\DataType\DateTime;
use PrashantDhungana\Fhir\Exception\ConnectionException;
use PrashantDhungana\Fhir\Exception\FhirException;
use PrashantDhungana\Fhir\Exception\RequestException;
use PrashantDhungana\Fhir\Tests\Support\FakeHttpClient;

final class FhirClientTest extends TestCase
{
    private const BASE = 'https://fhir.example.org/r4';

    private FakeHttpClient $http;

    /** @var list<int> */
    private array $sleeps = [];

    private CountingTokens $tokens;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
        $this->tokens = new CountingTokens();
    }

    public function test_read_sends_fhir_headers_and_bearer_token(): void
    {
        $this->http->queueJson(['resourceType' => 'Patient', 'id' => '123']);

        $patient = $this->client()->read('Patient', '123');

        $this->assertSame('123', $patient['id']);
        $request = $this->http->lastRequest();
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame(self::BASE.'/Patient/123', (string) $request->getUri());
        $this->assertSame('application/fhir+json', $request->getHeaderLine('Accept'));
        $this->assertSame('Bearer token-1', $request->getHeaderLine('Authorization'));
    }

    public function test_search_builds_fhir_style_query(): void
    {
        $this->http->queueJson(['resourceType' => 'Bundle', 'entry' => []]);

        $this->client()->search('Appointment', [
            'actor' => 'Patient/123',
            'status' => ['booked', 'arrived'],
            'service-type:code' => '101,102',
            '_has:PractitionerRole:practitioner:role' => '32',
            'active' => true,
            '_lastUpdated' => DateTime::after(new \DateTimeImmutable('2026-01-02T03:04:05+11:00')),
            'email' => 'a+b@example.com',
            'skipped' => null,
        ]);

        $this->assertSame(
            self::BASE.'/Appointment?actor=Patient/123&status=booked&status=arrived&service-type:code=101,102'
            .'&_has:PractitionerRole:practitioner:role=32&active=true&_lastUpdated=gt2026-01-01T16:04:05Z&email=a%2Bb%40example.com',
            (string) $this->http->lastRequest()->getUri(),
        );
    }

    public function test_next_page_url_is_requested_byte_for_byte(): void
    {
        // Opaque paging tokens break if the query is decoded and re-encoded.
        $next = self::BASE.'?_getpages=a1b2%2Fc3%3D%3D&_getpagesoffset=50&_count=50&_bundletype=searchset';
        $this->http->queueJson(['resourceType' => 'Bundle', 'entry' => []]);

        $this->client()->nextPage(['resourceType' => 'Bundle', 'link' => [['relation' => 'next', 'url' => $next]]]);

        $this->assertSame($next, (string) $this->http->lastRequest()->getUri());
    }

    public function test_next_page_is_null_on_last_page(): void
    {
        $this->assertNull($this->client()->nextPage(['resourceType' => 'Bundle', 'link' => [['relation' => 'self', 'url' => self::BASE.'/Patient']]]));
        $this->assertCount(0, $this->http->requests);
    }

    public function test_search_all_follows_pages_and_skips_includes(): void
    {
        $this->http
            ->queueJson($this->bundle([['Patient', '1', 'match'], ['Organization', 'o1', 'include']], self::BASE.'?page=2'))
            ->queueJson($this->bundle([['Patient', '2', 'match'], ['OperationOutcome', 'w', 'outcome']]));

        $ids = array_map(static fn (array $r) => $r['id'], iterator_to_array($this->client()->searchAll('Patient', ['_include' => 'Patient:organization']), false));

        $this->assertSame(['1', '2'], $ids);
        $this->assertCount(2, $this->http->requests);
    }

    public function test_pages_respects_max_pages_and_stops_on_repeated_next_link(): void
    {
        $loop = self::BASE.'?page=2';
        $this->http
            ->queueJson($this->bundle([['Patient', '1', 'match']], $loop))
            ->queueJson($this->bundle([['Patient', '2', 'match']], $loop));

        $pages = iterator_to_array($this->client()->pages('Patient'), false);

        $this->assertCount(2, $pages);
        $this->assertCount(2, $this->http->requests);

        $this->http->queueJson($this->bundle([['Patient', '1', 'match']], $loop));
        $this->assertCount(1, iterator_to_array($this->client()->pages('Patient', [], 1), false));
    }

    public function test_refuses_to_follow_links_to_another_origin(): void
    {
        $this->expectException(FhirException::class);
        $this->expectExceptionMessage('outside the configured FHIR server');

        $this->client()->nextPage(['link' => [['relation' => 'next', 'url' => 'https://evil.example/steal?token']]]);
    }

    public function test_create_posts_without_id_and_returns_body(): void
    {
        $this->http->queueJson(['resourceType' => 'Appointment', 'id' => 'new-1', 'status' => 'proposed'], 201);

        $created = $this->client()->create(['resourceType' => 'Appointment', 'id' => 'ignored', 'status' => 'proposed']);

        $this->assertSame('new-1', $created['id']);
        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(self::BASE.'/Appointment', (string) $request->getUri());
        $this->assertSame('application/fhir+json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('return=representation', $request->getHeaderLine('Prefer'));
        $this->assertArrayNotHasKey('id', json_decode((string) $request->getBody(), true));
    }

    public function test_create_reads_id_from_location_when_body_is_empty(): void
    {
        $this->http->queue(new Response(201, ['Location' => self::BASE.'/Appointment/abc-9/_history/1']));

        $created = $this->client()->create(['resourceType' => 'Appointment', 'status' => 'proposed']);

        $this->assertSame(['resourceType' => 'Appointment', 'id' => 'abc-9'], $created);
    }

    public function test_update_puts_to_id_and_sets_body_id(): void
    {
        $this->http->queueJson(['resourceType' => 'Patient', 'id' => '5', 'active' => false]);

        $this->client()->update(['resourceType' => 'Patient', 'active' => false], '5');

        $request = $this->http->lastRequest();
        $this->assertSame('PUT', $request->getMethod());
        $this->assertSame(self::BASE.'/Patient/5', (string) $request->getUri());
        $this->assertSame('5', json_decode((string) $request->getBody(), true)['id']);
    }

    public function test_update_without_id_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->client()->update(['resourceType' => 'Patient']);
    }

    public function test_error_carries_operation_outcome_and_hides_query(): void
    {
        $this->http->queueJson([
            'resourceType' => 'OperationOutcome',
            'issue' => [['severity' => 'error', 'code' => 'invalid', 'diagnostics' => 'Slot is required']],
        ], 422);

        try {
            $this->client()->search('Patient', ['email' => 'jane@example.com']);
            $this->fail('Expected RequestException');
        } catch (RequestException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertSame('/r4/Patient', $e->path);
            $this->assertSame('Slot is required', $e->issues()[0]['diagnostics']);
            $this->assertStringContainsString('HTTP 422: Slot is required', $e->getMessage());
            $this->assertStringNotContainsString('jane@example.com', $e->getMessage());
        }
    }

    public function test_401_refreshes_token_once(): void
    {
        $this->http
            ->queueJson(['resourceType' => 'OperationOutcome'], 401)
            ->queueJson(['resourceType' => 'Patient', 'id' => '1']);

        $this->client()->read('Patient', '1');

        $this->assertSame(1, $this->tokens->invalidations);
        $this->assertSame('Bearer token-2', $this->http->lastRequest()->getHeaderLine('Authorization'));
    }

    public function test_repeated_401_throws(): void
    {
        $this->http->queueJson(null, 401)->queueJson(null, 401);

        $this->expectException(RequestException::class);

        $this->client()->read('Patient', '1');
    }

    public function test_retries_idempotent_requests_on_transient_errors(): void
    {
        $this->http
            ->queueJson(null, 503)
            ->queue(new Response(429, ['Retry-After' => '2']))
            ->queueJson(['resourceType' => 'Patient', 'id' => '1']);

        $this->client()->read('Patient', '1');

        $this->assertCount(3, $this->http->requests);
        $this->assertSame([200, 2000], $this->sleeps);
    }

    public function test_does_not_retry_post(): void
    {
        $this->http->queueJson(null, 503);

        $this->expectException(RequestException::class);

        try {
            $this->client()->create(['resourceType' => 'Appointment']);
        } finally {
            $this->assertCount(1, $this->http->requests);
        }
    }

    public function test_connection_failure_after_retries_throws_connection_exception(): void
    {
        $failure = new ConnectException('Connection refused', new Request('GET', self::BASE));
        $this->http->queue($failure)->queue($failure)->queue($failure);

        $this->expectException(ConnectionException::class);

        $this->client()->read('Patient', '1');
    }

    public function test_operation_calls_custom_endpoint(): void
    {
        $this->http->queueJson(['resourceType' => 'Bundle']);

        $this->client()->operation('Slot/$find', ['schedule' => 'Schedule/abc', 'start' => '2026-11-20']);

        $this->assertSame(self::BASE.'/Slot/$find?schedule=Schedule/abc&start=2026-11-20', (string) $this->http->lastRequest()->getUri());
    }

    public function test_binary_access_read_returns_content_and_type(): void
    {
        $this->http->queue(new Response(200, ['Content-Type' => 'application/pdf; charset=binary'], '%PDF-1.7'));

        $binary = $this->client()->binaryAccessRead('DocumentReference', 'd1', 'DocumentReference.content.attachment');

        $this->assertSame('%PDF-1.7', $binary->content);
        $this->assertSame('application/pdf', $binary->contentType);
        $this->assertSame(
            self::BASE.'/DocumentReference/d1/$binary-access-read?path=DocumentReference.content.attachment',
            (string) $this->http->lastRequest()->getUri(),
        );
    }

    public function test_binary_access_write_sends_raw_bytes(): void
    {
        $this->http->queue(new Response(200));

        $this->client()->binaryAccessWrite('DocumentReference', 'd1', 'DocumentReference.content.attachment', "\x89PNG", 'image/png');

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('image/png', $request->getHeaderLine('Content-Type'));
        $this->assertSame("\x89PNG", (string) $request->getBody());
    }

    public function test_works_without_a_token_provider(): void
    {
        $this->http->queueJson(['resourceType' => 'CapabilityStatement']);

        $this->client(withTokens: false)->send('GET', 'metadata');

        $this->assertFalse($this->http->lastRequest()->hasHeader('Authorization'));
    }

    private function client(bool $withTokens = true): FhirClient
    {
        $factory = new HttpFactory();

        return new FhirClient(
            self::BASE.'/',
            $this->http,
            $factory,
            $factory,
            $withTokens ? $this->tokens : null,
            sleep: function (int $ms): void {
                $this->sleeps[] = $ms;
            },
        );
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $entries
     * @return array<string, mixed>
     */
    private function bundle(array $entries, ?string $next = null): array
    {
        $bundle = [
            'resourceType' => 'Bundle',
            'type' => 'searchset',
            'entry' => array_map(static fn (array $e) => [
                'resource' => ['resourceType' => $e[0], 'id' => $e[1]],
                'search' => ['mode' => $e[2]],
            ], $entries),
        ];

        if ($next !== null) {
            $bundle['link'] = [['relation' => 'next', 'url' => $next]];
        }

        return $bundle;
    }
}

final class CountingTokens implements AccessTokenProvider
{
    public int $invalidations = 0;

    public function getAccessToken(): string
    {
        return 'token-'.($this->invalidations + 1);
    }

    public function invalidate(): void
    {
        $this->invalidations++;
    }
}
