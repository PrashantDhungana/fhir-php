<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Builder;

use PHPUnit\Framework\TestCase;
use PrashantDhungana\Fhir\Builder\AppointmentBuilder;
use PrashantDhungana\Fhir\Builder\BundleBuilder;
use PrashantDhungana\Fhir\Client\BundleResponse;
use PrashantDhungana\Fhir\Exception\RequestException;
use PrashantDhungana\Fhir\Tests\Support\FakeHttpClient;
use PrashantDhungana\Fhir\Tests\Support\MakesClient;

final class BundleBuilderTest extends TestCase
{
    use MakesClient;

    private int $uuid = 0;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
    }

    public function test_transaction_links_entries_with_placeholders(): void
    {
        $tx = BundleBuilder::transaction($this->uuids());

        $patientRef = $tx->create(
            ['resourceType' => 'Patient', 'id' => 'dropped', 'identifier' => [['system' => 'http://example.org/mrn', 'value' => '123']]],
            ifNoneExist: 'identifier=http://example.org/mrn|123',
        );
        $appointmentRef = $tx->create(
            AppointmentBuilder::make()->patient($patientRef)->primaryPerformer('doc-1')->toArray(),
        );

        $bundle = $tx->toArray();

        $this->assertSame('urn:uuid:00000000-0000-4000-8000-000000000001', $patientRef);
        $this->assertSame('transaction', $bundle['type']);
        $this->assertCount(2, $bundle['entry']);
        $this->assertSame($patientRef, $bundle['entry'][0]['fullUrl']);
        $this->assertArrayNotHasKey('id', $bundle['entry'][0]['resource']);
        $this->assertSame(['method' => 'POST', 'url' => 'Patient', 'ifNoneExist' => 'identifier=http://example.org/mrn|123'], $bundle['entry'][0]['request']);
        $this->assertSame($appointmentRef, $bundle['entry'][1]['fullUrl']);
        // The appointment points at the placeholder, not at "Patient/urn:uuid:...".
        $this->assertSame($patientRef, $bundle['entry'][1]['resource']['participant'][0]['actor']['reference']);
    }

    public function test_other_entry_kinds(): void
    {
        $bundle = BundleBuilder::batch($this->uuids())
            ->update(['resourceType' => 'Patient', 'active' => false], '1', ifMatch: '2')
            ->updateIfUnchanged(['resourceType' => 'Patient', 'id' => '2', 'meta' => ['versionId' => '5']])
            ->conditionalUpdate(['resourceType' => 'Patient', 'id' => 'x'], '?identifier=http://example.org/mrn|9')
            ->delete('Appointment', 'a1')
            ->conditionalDelete('Appointment', 'patient=Patient/1&status=proposed')
            ->read('/Patient/1')
            ->toArray();

        $this->assertSame('batch', $bundle['type']);
        $this->assertSame([
            ['method' => 'PUT', 'url' => 'Patient/1', 'ifMatch' => 'W/"2"'],
            ['method' => 'PUT', 'url' => 'Patient/2', 'ifMatch' => 'W/"5"'],
            ['method' => 'PUT', 'url' => 'Patient?identifier=http://example.org/mrn|9'],
            ['method' => 'DELETE', 'url' => 'Appointment/a1'],
            ['method' => 'DELETE', 'url' => 'Appointment?patient=Patient/1&status=proposed'],
            ['method' => 'GET', 'url' => 'Patient/1'],
        ], array_column($bundle['entry'], 'request'));
        $this->assertSame('1', $bundle['entry'][0]['resource']['id']);
        $this->assertArrayNotHasKey('id', $bundle['entry'][2]['resource']);
    }

    public function test_empty_bundle_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        BundleBuilder::transaction()->toArray();
    }

    public function test_default_uuids_are_valid_v4_and_unique(): void
    {
        $tx = BundleBuilder::transaction();
        $a = $tx->create(['resourceType' => 'Patient']);
        $b = $tx->create(['resourceType' => 'Patient']);

        $this->assertMatchesRegularExpression('/^urn:uuid:[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $a);
        $this->assertNotSame($a, $b);
    }

    public function test_submit_posts_to_base_and_maps_results(): void
    {
        $tx = BundleBuilder::transaction($this->uuids());
        $patientRef = $tx->create(['resourceType' => 'Patient']);
        $appointmentRef = $tx->create(['resourceType' => 'Appointment', 'status' => 'proposed', 'participant' => []]);

        $this->http->queueJson([
            'resourceType' => 'Bundle',
            'type' => 'transaction-response',
            'entry' => [
                ['response' => ['status' => '201 Created', 'location' => 'Patient/p-9/_history/1']],
                ['response' => ['status' => '201'], 'resource' => ['resourceType' => 'Appointment', 'id' => 'a-7']],
            ],
        ]);

        $response = $this->makeClient()->submit($tx);

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(self::BASE, (string) $request->getUri());
        $this->assertSame('transaction', json_decode((string) $request->getBody(), true)['type']);

        $this->assertSame('p-9', $response->id($patientRef));
        $this->assertSame('a-7', $response->id($appointmentRef));
        $this->assertSame(201, $response->status(0));
        $this->assertSame('Patient/p-9/_history/1', $response->location($patientRef));
        $this->assertSame([$patientRef => 'p-9', $appointmentRef => 'a-7'], $response->ids());
        $this->assertSame([], $response->failures());
    }

    public function test_batch_reports_per_entry_failures(): void
    {
        $request = BundleBuilder::batch($this->uuids())->read('Patient/1')->read('Patient/missing')->toArray();
        $response = new BundleResponse($request, [
            'resourceType' => 'Bundle',
            'entry' => [
                ['response' => ['status' => '200 OK'], 'resource' => ['resourceType' => 'Patient', 'id' => '1']],
                ['response' => ['status' => '404 Not Found', 'outcome' => ['resourceType' => 'OperationOutcome']]],
            ],
        ]);

        $this->assertTrue($response->succeeded(0));
        $this->assertFalse($response->succeeded(1));
        $this->assertSame([1], $response->failures());
        $this->assertSame('OperationOutcome', $response->outcome(1)['resourceType']);
        $this->assertSame('1', $response->resource(0)['id']);
        $this->assertSame(2, $response->count());
    }

    public function test_unknown_entry_lookup_throws(): void
    {
        $response = new BundleResponse(['entry' => []], ['entry' => []]);

        $this->expectException(\OutOfBoundsException::class);

        $response->id('urn:uuid:nope');
    }

    public function test_failed_transaction_throws(): void
    {
        $this->http->queueJson(['resourceType' => 'OperationOutcome', 'issue' => [['diagnostics' => 'Patient is invalid']]], 400);

        $this->expectException(RequestException::class);
        $this->expectExceptionMessage('Patient is invalid');

        $tx = BundleBuilder::transaction();
        $tx->create(['resourceType' => 'Patient']);
        $this->makeClient()->submit($tx);
    }

    public function test_submit_rejects_non_transaction_bundles(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->makeClient()->submit(['resourceType' => 'Bundle', 'type' => 'searchset']);
    }

    /**
     * @return \Closure(): string
     */
    private function uuids(): \Closure
    {
        return function (): string {
            return sprintf('00000000-0000-4000-8000-%012d', ++$this->uuid);
        };
    }
}
