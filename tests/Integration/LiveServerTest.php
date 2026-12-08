<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use PrashantDhungana\Fhir\Builder\AppointmentBuilder;
use PrashantDhungana\Fhir\Builder\BundleBuilder;
use PrashantDhungana\Fhir\Bundle;
use PrashantDhungana\Fhir\Client\FhirClient;
use PrashantDhungana\Fhir\DataType\HumanName;
use PrashantDhungana\Fhir\DataType\Identifier;
use PrashantDhungana\Fhir\Exception\RequestException;
use PrashantDhungana\Fhir\Exception\VersionConflictException;
use PrashantDhungana\Fhir\Resource\AllergyIntolerance;
use PrashantDhungana\Fhir\Resource\Appointment;
use PrashantDhungana\Fhir\Resource\DocumentReference;
use PrashantDhungana\Fhir\Resource\ParticipationType;

/**
 * Runs the client against a real FHIR R4 server. Not part of the default suite:
 *
 *     vendor/bin/phpunit --testsuite integration
 *
 * Defaults to the public HAPI test server. Point it elsewhere with
 * FHIR_INTEGRATION_URL (and FHIR_INTEGRATION_TOKEN for a bearer token).
 *
 * Only synthetic data is written, under a test identifier system, and everything
 * created is deleted afterwards. Never point this at a server with real patients.
 */
#[Group('integration')]
final class LiveServerTest extends TestCase
{
    private const DEFAULT_URL = 'https://hapi.fhir.org/baseR4';

    private const ID_SYSTEM = 'http://example.org/fhir-php-integration-test';

    private static FhirClient $fhir;

    private static string $run;

    /** @var list<string> "Type/id", deleted in reverse order */
    private static array $created = [];

    /** @var array<string, mixed> */
    private static array $patient;

    public static function setUpBeforeClass(): void
    {
        $url = getenv('FHIR_INTEGRATION_URL') ?: self::DEFAULT_URL;
        $token = getenv('FHIR_INTEGRATION_TOKEN') ?: null;

        self::$fhir = FhirClient::make(
            $url,
            $token === null ? null : new \PrashantDhungana\Fhir\Auth\StaticTokenProvider($token),
            guzzleOptions: ['timeout' => 90, 'connect_timeout' => 20],
        );
        self::$run = bin2hex(random_bytes(6));
        self::$created = [];

        try {
            self::$fhir->send('GET', 'metadata');
        } catch (\Throwable $e) {
            self::markTestSkipped("FHIR server {$url} is not reachable: {$e->getMessage()}");
        }

        self::$patient = self::remember(self::$fhir->create(self::patient('a')));
    }

    public static function tearDownAfterClass(): void
    {
        foreach (array_reverse(self::$created) as $reference) {
            [$type, $id] = explode('/', $reference, 2);

            try {
                self::$fhir->delete($type, $id);
            } catch (\Throwable $e) {
                // Don't fail the run over cleanup, but say what was left behind.
                fwrite(STDERR, "\nCould not delete test resource {$reference}: {$e->getMessage()}\n");
            }
        }
    }

    public function test_capability_statement_is_r4(): void
    {
        $capability = self::$fhir->send('GET', 'metadata');

        $this->assertSame('CapabilityStatement', $capability['resourceType'] ?? null);
        $this->assertStringStartsWith('4.0', (string) ($capability['fhirVersion'] ?? ''));
    }

    public function test_read_returns_version_and_data(): void
    {
        $read = self::$fhir->read('Patient', self::$patient['id']);

        $this->assertNotNull($read['meta']['versionId'] ?? null);
        $this->assertSame('Fhirphp a', HumanName::given(HumanName::primary($read['name'] ?? [])));
    }

    public function test_conditional_create_returns_existing_resource(): void
    {
        $again = self::$fhir->create(self::patient('a'), ifNoneExist: 'identifier='.self::ID_SYSTEM.'|'.self::$run.'-a');

        $this->assertSame(self::$patient['id'], $again['id'] ?? null);
    }

    public function test_search_with_get_and_post(): void
    {
        $byIdentifier = self::$fhir->search('Patient', ['identifier' => self::ID_SYSTEM.'|'.self::$run.'-a']);
        $byEmail = self::$fhir->search('Patient', ['email' => 'it-'.self::$run.'-a@example.org'], viaPost: true);

        $this->assertSame([self::$patient['id']], array_column(Bundle::matches($byIdentifier), 'id'));
        $this->assertSame([self::$patient['id']], array_column(Bundle::matches($byEmail), 'id'));
    }

    public function test_pagination_follows_server_next_links(): void
    {
        $ids = [];
        $pages = 0;

        foreach (self::$fhir->pages('Patient', ['_count' => 5, '_sort' => '_id'], maxPages: 3) as $bundle) {
            $pages++;
            array_push($ids, ...array_column(Bundle::matches($bundle), 'id'));
        }

        $this->assertSame(3, $pages);
        $this->assertCount(15, $ids);
        $this->assertCount(15, array_unique($ids), 'Pages overlapped, so a next link was not followed correctly.');
    }

    public function test_empty_search(): void
    {
        $results = iterator_to_array(self::$fhir->searchAll('Patient', ['identifier' => self::ID_SYSTEM.'|nobody-'.self::$run]), false);

        $this->assertSame([], $results);
    }

    public function test_versioned_update_conflict_and_modify(): void
    {
        $current = self::$fhir->read('Patient', self::$patient['id']);
        $current['active'] = false;
        $saved = self::$fhir->updateIfUnchanged($current);
        $this->assertNotSame($current['meta']['versionId'], $saved['meta']['versionId'] ?? null);

        $stale = $current; // still carries the old versionId
        $stale['gender'] = 'unknown';
        try {
            self::$fhir->updateIfUnchanged($stale);
            $this->fail('A stale update was accepted.');
        } catch (VersionConflictException $e) {
            $this->assertContains($e->statusCode, [409, 412]);
        }

        $modified = self::$fhir->modify('Patient', self::$patient['id'], static function (array $patient): array {
            $patient['gender'] = 'other';

            return $patient;
        });
        $this->assertSame('other', $modified['gender'] ?? null);
        $this->assertFalse(self::$fhir->read('Patient', self::$patient['id'])['active'] ?? null, 'modify() lost an earlier change.');
    }

    public function test_transaction_resolves_placeholder_references(): void
    {
        $tx = BundleBuilder::transaction();
        $patientRef = $tx->create(self::patient('b'));
        $appointmentRef = $tx->create(
            AppointmentBuilder::make()
                ->between('2030-01-15T22:00:00Z', '2030-01-15T22:15:00Z')
                ->inTimezone('Australia/Sydney')
                ->patient($patientRef)
                ->serviceType('http://example.org/appointment-type', '101', 'Integration test')
                ->minutesDuration(15)
                ->comment('fhir-php integration test')
                ->toArray(),
        );

        $response = self::$fhir->submit($tx);
        $this->assertSame([], $response->failures());

        $patientId = $response->id($patientRef);
        $appointmentId = $response->id($appointmentRef);
        $this->assertNotNull($patientId);
        $this->assertNotNull($appointmentId);
        self::$created[] = 'Patient/'.$patientId;
        self::$created[] = 'Appointment/'.$appointmentId;

        $appointment = Appointment::fromArray(self::$fhir->read('Appointment', $appointmentId));
        $this->assertSame($patientId, $appointment->participantId('Patient'));
        $this->assertTrue($appointment->participantsOfType('Patient')[0]->hasType(ParticipationType::SUBJECT));
        $this->assertSame((new \DateTimeImmutable('2030-01-15T22:00:00Z'))->getTimestamp(), $appointment->start?->getTimestamp());
        $this->assertSame('101', $appointment->serviceTypeCode());
        $this->assertSame('fhir-php integration test', $appointment->description);
    }

    public function test_batch_reports_each_entry(): void
    {
        $response = self::$fhir->submit(
            BundleBuilder::batch()
                ->read('Patient/'.self::$patient['id'])
                ->read('Patient/fhir-php-missing-'.self::$run)
                ->read('Patient?identifier='.self::ID_SYSTEM.'|'.self::$run.'-a'),
        );

        $this->assertTrue($response->succeeded(0));
        $this->assertFalse($response->succeeded(1));
        $this->assertTrue($response->succeeded(2));
        $this->assertSame([1], $response->failures());
        $this->assertSame(self::$patient['id'], $response->resource(0)['id'] ?? null);
    }

    public function test_allergy_intolerance_round_trip(): void
    {
        $created = self::remember(self::$fhir->create([
            'resourceType' => 'AllergyIntolerance',
            'clinicalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical', 'code' => 'active']]],
            'type' => 'allergy',
            'category' => ['medication'],
            'code' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => '764146007', 'display' => 'Penicillin']]],
            'patient' => ['reference' => 'Patient/'.self::$patient['id']],
            'reaction' => [['manifestation' => [['text' => 'Hives']], 'severity' => 'mild']],
        ]));

        $allergy = AllergyIntolerance::fromArray(self::$fhir->read('AllergyIntolerance', $created['id']));

        $this->assertSame('Penicillin', $allergy->name);
        $this->assertTrue($allergy->isActive());
        $this->assertSame(self::$patient['id'], $allergy->patientId);
        $this->assertSame(['Hives'], $allergy->reactions[0]->manifestations);
    }

    public function test_document_reference_round_trip_and_binary_read(): void
    {
        $created = self::remember(self::$fhir->create([
            'resourceType' => 'DocumentReference',
            'status' => 'current',
            'subject' => ['reference' => 'Patient/'.self::$patient['id']],
            'content' => [['attachment' => ['contentType' => 'text/plain', 'title' => 'it.txt', 'data' => base64_encode('hello from fhir-php')]]],
        ]));

        $document = DocumentReference::fromArray(self::$fhir->read('DocumentReference', $created['id']));
        $this->assertSame(self::$patient['id'], $document->subjectId('Patient'));
        $this->assertSame('text/plain', $document->primaryAttachment()?->contentType);

        try {
            $binary = self::$fhir->binaryAccessRead('DocumentReference', $created['id'], DocumentReference::ATTACHMENT_PATH);
        } catch (RequestException $e) {
            // $binary-access-read is optional in FHIR; the public HAPI server has it switched off.
            $this->markTestIncomplete("Server does not support \$binary-access-read (HTTP {$e->statusCode}).");
        }

        $this->assertSame('hello from fhir-php', $binary->content);
    }

    public function test_missing_resource_gives_operation_outcome(): void
    {
        try {
            self::$fhir->read('Patient', 'fhir-php-missing-'.self::$run);
            $this->fail('Expected RequestException');
        } catch (RequestException $e) {
            $this->assertContains($e->statusCode, [404, 410]);
            $this->assertNotNull($e->operationOutcome);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function patient(string $suffix): array
    {
        return [
            'resourceType' => 'Patient',
            'identifier' => [Identifier::make(self::ID_SYSTEM, self::$run.'-'.$suffix)],
            'name' => [['use' => 'official', 'family' => 'Integrationtest', 'given' => ['Fhirphp', $suffix]]],
            'telecom' => [['system' => 'email', 'value' => 'it-'.self::$run.'-'.$suffix.'@example.org']],
            'active' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $resource
     * @return array<string, mixed>
     */
    private static function remember(array $resource): array
    {
        self::$created[] = $resource['resourceType'].'/'.$resource['id'];

        return $resource;
    }
}
