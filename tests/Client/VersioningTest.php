<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Client;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use PrashantDhungana\Fhir\Client\ETag;
use PrashantDhungana\Fhir\Exception\FhirException;
use PrashantDhungana\Fhir\Exception\RequestException;
use PrashantDhungana\Fhir\Exception\VersionConflictException;
use PrashantDhungana\Fhir\Tests\Support\FakeHttpClient;
use PrashantDhungana\Fhir\Tests\Support\MakesClient;

final class VersioningTest extends TestCase
{
    use MakesClient;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
    }

    public function test_etag_helpers(): void
    {
        $this->assertSame('W/"3"', ETag::fromVersionId('3'));
        $this->assertSame('3', ETag::toVersionId('W/"3"'));
        $this->assertSame('3', ETag::toVersionId('"3"'));
        $this->assertNull(ETag::toVersionId(''));
        $this->assertSame('W/"3"', ETag::normalise('3'));
        $this->assertSame('W/"3"', ETag::normalise('W/"3"'));
        $this->assertSame('3', ETag::versionIdOf(['meta' => ['versionId' => 3]]));
    }

    public function test_update_sends_if_match(): void
    {
        $this->http->queueJson(['resourceType' => 'Patient', 'id' => '1', 'meta' => ['versionId' => '4']]);

        $this->makeClient()->update(['resourceType' => 'Patient', 'id' => '1'], ifMatch: '3');

        $this->assertSame('W/"3"', $this->http->lastRequest()->getHeaderLine('If-Match'));
    }

    public function test_update_if_unchanged_uses_meta_version(): void
    {
        $this->http->queueJson(['resourceType' => 'Patient', 'id' => '1']);

        $this->makeClient()->updateIfUnchanged(['resourceType' => 'Patient', 'id' => '1', 'meta' => ['versionId' => '7']]);

        $this->assertSame('W/"7"', $this->http->lastRequest()->getHeaderLine('If-Match'));
    }

    public function test_update_if_unchanged_requires_a_version(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->makeClient()->updateIfUnchanged(['resourceType' => 'Patient', 'id' => '1']);
    }

    public function test_412_is_a_version_conflict(): void
    {
        $this->http->queueJson(['resourceType' => 'OperationOutcome', 'issue' => [['diagnostics' => 'Version mismatch']]], 412);

        try {
            $this->makeClient()->update(['resourceType' => 'Patient', 'id' => '1'], ifMatch: '3');
            $this->fail('Expected VersionConflictException');
        } catch (VersionConflictException $e) {
            $this->assertInstanceOf(RequestException::class, $e);
            $this->assertSame(412, $e->statusCode);
        }
    }

    public function test_409_is_a_version_conflict_only_with_if_match(): void
    {
        $this->http->queueJson(null, 409)->queueJson(null, 409);

        try {
            $this->makeClient()->update(['resourceType' => 'Patient', 'id' => '1'], ifMatch: '3');
            $this->fail('Expected VersionConflictException');
        } catch (VersionConflictException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->makeClient()->update(['resourceType' => 'Patient', 'id' => '1']);
            $this->fail('Expected RequestException');
        } catch (RequestException $e) {
            $this->assertNotInstanceOf(VersionConflictException::class, $e);
        }
    }

    public function test_read_fills_version_from_etag_header(): void
    {
        $this->http->queue(new Response(200, ['ETag' => 'W/"9"'], '{"resourceType":"Patient","id":"1"}'));

        $patient = $this->makeClient()->read('Patient', '1');

        $this->assertSame('9', $patient['meta']['versionId']);
    }

    public function test_modify_retries_after_a_conflict(): void
    {
        $this->http
            ->queueJson(['resourceType' => 'Appointment', 'id' => 'a1', 'status' => 'booked', 'meta' => ['versionId' => '1']])
            ->queueJson(null, 412)
            ->queueJson(['resourceType' => 'Appointment', 'id' => 'a1', 'status' => 'booked', 'comment' => 'edited elsewhere', 'meta' => ['versionId' => '2']])
            ->queueJson(['resourceType' => 'Appointment', 'id' => 'a1', 'status' => 'cancelled', 'meta' => ['versionId' => '3']]);

        $calls = 0;
        $saved = $this->makeClient()->modify('Appointment', 'a1', function (array $appointment) use (&$calls) {
            $calls++;
            $appointment['status'] = 'cancelled';

            return $appointment;
        });

        $this->assertSame(2, $calls);
        $this->assertSame('cancelled', $saved['status']);
        $this->assertCount(4, $this->http->requests);

        $put = $this->http->lastRequest();
        $this->assertSame('PUT', $put->getMethod());
        $this->assertSame('W/"2"', $put->getHeaderLine('If-Match'));
        // The other edit made between attempts is kept, not overwritten.
        $this->assertSame('edited elsewhere', json_decode((string) $put->getBody(), true)['comment']);
    }

    public function test_modify_gives_up_after_max_attempts(): void
    {
        for ($i = 1; $i <= 2; $i++) {
            $this->http
                ->queueJson(['resourceType' => 'Patient', 'id' => '1', 'active' => true, 'meta' => ['versionId' => (string) $i]])
                ->queueJson(null, 412);
        }

        $this->expectException(VersionConflictException::class);

        $this->makeClient()->modify('Patient', '1', static fn (array $p) => ['active' => false] + $p, maxAttempts: 2);
    }

    public function test_modify_skips_the_write_when_nothing_changed(): void
    {
        $this->http->queueJson(['resourceType' => 'Patient', 'id' => '1', 'meta' => ['versionId' => '1']]);

        $this->makeClient()->modify('Patient', '1', static fn (array $p) => $p);

        $this->assertCount(1, $this->http->requests);
    }

    public function test_modify_refuses_unversioned_resources(): void
    {
        $this->http->queueJson(['resourceType' => 'Patient', 'id' => '1']);

        $this->expectException(FhirException::class);
        $this->expectExceptionMessage('safe update is not possible');

        $this->makeClient()->modify('Patient', '1', static fn (array $p) => $p);
    }

    public function test_conditional_create_and_versioned_delete_headers(): void
    {
        $this->http->queueJson(['resourceType' => 'Patient', 'id' => '1'], 200)->queue(new Response(204));

        $client = $this->makeClient();
        $client->create(['resourceType' => 'Patient'], ifNoneExist: 'identifier=http://example.org/mrn|123');
        $this->assertSame('identifier=http://example.org/mrn|123', $this->http->lastRequest()->getHeaderLine('If-None-Exist'));

        $client->delete('Patient', '1', ifMatch: '5');
        $this->assertSame('W/"5"', $this->http->lastRequest()->getHeaderLine('If-Match'));
    }
}
