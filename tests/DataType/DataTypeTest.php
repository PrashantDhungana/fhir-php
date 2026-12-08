<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\DataType;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrashantDhungana\Fhir\Client\Query;
use PrashantDhungana\Fhir\DataType\CodeableConcept;
use PrashantDhungana\Fhir\DataType\ContactPoint;
use PrashantDhungana\Fhir\DataType\DateTime;
use PrashantDhungana\Fhir\DataType\Extension;
use PrashantDhungana\Fhir\DataType\HumanName;
use PrashantDhungana\Fhir\DataType\Identifier;
use PrashantDhungana\Fhir\DataType\Reference;

final class DataTypeTest extends TestCase
{
    public function test_codeable_concept_text_prefers_text_then_display_then_code(): void
    {
        $this->assertSame('Peanut', CodeableConcept::text(['text' => 'Peanut', 'coding' => [['display' => 'Arachis']]]));
        $this->assertSame('Arachis', CodeableConcept::text(['text' => ' ', 'coding' => [['code' => 'x'], ['display' => 'Arachis']]]));
        $this->assertSame('256349002', CodeableConcept::text(['coding' => [['system' => 'http://snomed.info/sct', 'code' => '256349002']]]));
        $this->assertNull(CodeableConcept::text([]));
        $this->assertNull(CodeableConcept::text(null));
    }

    public function test_codeable_concept_code_by_system(): void
    {
        $concept = ['coding' => [
            ['system' => 'http://example.org/appointment-type', 'code' => '101'],
            ['system' => 'http://example.org/CodeSystem/appointment-type-service-type', 'code' => 3],
        ]];

        $this->assertSame('101', CodeableConcept::code($concept));
        $this->assertSame('3', CodeableConcept::code($concept, 'appointment-type-service-type', systemContains: true));
        $this->assertNull(CodeableConcept::code($concept, 'http://other'));
        $this->assertTrue(CodeableConcept::hasCode($concept, 'http://example.org/appointment-type', '101'));
    }

    public function test_identifier_by_system_and_type(): void
    {
        $identifiers = [
            ['system' => 'http://ns.electronichealth.net.au/id/medicare-number', 'value' => '2123456701'],
            ['type' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v2-0203', 'code' => 'MR']]], 'value' => ' MRN-9 '],
            ['system' => 'http://example.org/empty', 'value' => ''],
        ];

        $this->assertSame('2123456701', Identifier::value($identifiers, 'http://ns.electronichealth.net.au/id/medicare-number'));
        $this->assertSame('MRN-9', Identifier::valueByType($identifiers, 'MR'));
        $this->assertNull(Identifier::valueByType($identifiers, 'MR', 'http://other'));
        $this->assertNull(Identifier::value($identifiers, 'http://example.org/empty'));
        $this->assertNull(Identifier::value(null, 'x'));
    }

    public function test_contact_point_skips_ended_entries(): void
    {
        $telecom = [
            ['system' => 'email', 'value' => 'old@example.com', 'period' => ['end' => '2020-01-01']],
            ['system' => 'phone', 'value' => '0400 000 000', 'use' => 'mobile'],
            ['system' => 'email', 'value' => ' Jane@Example.COM '],
        ];

        $this->assertSame('jane@example.com', ContactPoint::email($telecom));
        $this->assertSame('0400 000 000', ContactPoint::value($telecom, 'phone', 'mobile'));
        $this->assertNull(ContactPoint::value($telecom, 'phone', 'home'));
    }

    public function test_human_name_helpers(): void
    {
        $names = [
            ['use' => 'official', 'family' => 'Citizen', 'given' => ['Jane', ' Mary '], 'prefix' => ['Dr']],
            ['use' => 'usual', 'given' => ['Janey'], 'text' => 'Janey C'],
        ];

        $this->assertSame('Janey', HumanName::given(HumanName::find($names, 'usual')));
        $this->assertSame('Janey C', HumanName::full(HumanName::find($names, 'usual')));
        $this->assertSame('Dr Jane Mary Citizen', HumanName::full(HumanName::primary($names)));
        $this->assertSame('Citizen', HumanName::family($names[0]));
        $this->assertNull(HumanName::given(['use' => 'usual']));
        $this->assertNull(HumanName::find($names, 'maiden'));
    }

    /**
     * @return iterable<string, array{0: string|array<string, string>|null, 1: ?string, 2: ?string}>
     */
    public static function references(): iterable
    {
        yield 'relative' => ['Patient/123', 'Patient', '123'];
        yield 'versioned' => ['Patient/123/_history/4', 'Patient', '123'];
        yield 'absolute' => ['https://fhir.example.org/r4/HealthcareService/abc-1', 'HealthcareService', 'abc-1'];
        yield 'element' => [['reference' => 'Schedule/s.1'], 'Schedule', 's.1'];
        yield 'contained' => ['#slot-1', null, null];
        yield 'garbage' => ['not a reference', null, null];
        yield 'null' => [null, null, null];
    }

    /**
     * @param  string|array<string, string>|null  $reference
     */
    #[DataProvider('references')]
    public function test_reference_parsing(string|array|null $reference, ?string $type, ?string $id): void
    {
        $this->assertSame($type, Reference::type($reference));
        $this->assertSame($id, Reference::id($reference));
    }

    public function test_reference_id_filters_by_type_and_make_is_idempotent(): void
    {
        $this->assertNull(Reference::id('Practitioner/9', 'Patient'));
        $this->assertSame('9', Reference::id('Practitioner/9', 'Practitioner'));
        $this->assertSame('Schedule/abc', Reference::make('Schedule', 'abc'));
        $this->assertSame('Schedule/abc', Reference::make('Schedule', 'Schedule/abc'));
        $this->assertTrue(Reference::isContained(['reference' => '#slot-1']));
    }

    public function test_date_time_formats(): void
    {
        $this->assertSame('2026-11-20T09:00:00+11:00', DateTime::toFhir('2026-11-19T22:00:00Z', 'Australia/Sydney'));
        $this->assertSame('2026-11-19T22:00:00+00:00', DateTime::toFhir('2026-11-19 22:00:00'));
        $this->assertSame('2026-11-19T22:00:00.000Z', DateTime::toInstant(new \DateTimeImmutable('2026-11-20T09:00:00+11:00')));
        $this->assertSame('ge2026-11-19T22:00:00Z', DateTime::prefixed('ge', new \DateTimeImmutable('2026-11-20T09:00:00+11:00')));
        $this->assertNull(DateTime::parse('not a date'));
        $this->assertNull(DateTime::parse(''));
    }

    public function test_extension_lookup_and_value(): void
    {
        $extensions = [
            ['url' => 'http://example.org/StructureDefinition/appointment-status-history', 'extension' => []],
            ['url' => 'http://example.org/StructureDefinition/note', 'valueString' => 'hello'],
        ];

        $this->assertCount(1, Extension::all($extensions, 'appointment-status-history', urlContains: true));
        $this->assertSame('hello', Extension::value(Extension::find($extensions, 'http://example.org/StructureDefinition/note')));
        $this->assertNull(Extension::find($extensions, 'missing'));
    }

    public function test_query_append_keeps_existing_query(): void
    {
        $this->assertSame('https://x/a?b=%2F&c=1', Query::append('https://x/a?b=%2F', 'c=1'));
        $this->assertSame('https://x/a?c=1', Query::append('https://x/a', 'c=1'));
        $this->assertSame('https://x/a', Query::append('https://x/a', ''));
        $this->assertSame('code=http://loinc.org|1234-5', Query::build(['code' => 'http://loinc.org|1234-5']));
    }
}
