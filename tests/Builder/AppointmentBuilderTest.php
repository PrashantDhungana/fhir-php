<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Builder;

use PHPUnit\Framework\TestCase;
use PrashantDhungana\Fhir\Builder\AppointmentBuilder;
use PrashantDhungana\Fhir\Resource\Appointment;
use PrashantDhungana\Fhir\Resource\ParticipationType;

final class AppointmentBuilderTest extends TestCase
{
    public function test_builds_booking_with_contained_slot(): void
    {
        $resource = AppointmentBuilder::make()
            ->between('2026-11-19T22:00:00Z', '2026-11-19T22:15:00Z')
            ->inTimezone('Australia/Sydney')
            ->patient('p-1')
            ->primaryPerformer('doc-1')
            ->attender('PractitionerRole/nurse-1', 'Nurse')
            ->location('HealthcareService/hs-1')
            ->serviceType('http://example.org/appointment-type', '101', 'Initial consult')
            ->minutesDuration(15)
            ->description('Initial consult')
            ->identifier('http://example.org/authoring-key', 'MyApp~abc')
            ->containedSlot('sch-1')
            ->toArray();

        $this->assertSame('Appointment', $resource['resourceType']);
        $this->assertSame('proposed', $resource['status']);
        $this->assertSame('2026-11-20T09:00:00+11:00', $resource['start']);
        $this->assertSame('2026-11-20T09:15:00+11:00', $resource['end']);
        $this->assertSame(15, $resource['minutesDuration']);
        $this->assertSame([['system' => 'http://example.org/authoring-key', 'value' => 'MyApp~abc']], $resource['identifier']);
        $this->assertSame([[
            'resourceType' => 'Slot',
            'id' => 'slot-1',
            'schedule' => ['reference' => 'Schedule/sch-1'],
            'status' => 'free',
            'start' => '2026-11-20T09:00:00+11:00',
            'end' => '2026-11-20T09:15:00+11:00',
        ]], $resource['contained']);
        $this->assertSame([['reference' => '#slot-1']], $resource['slot']);

        $this->assertSame(
            ['Patient/p-1', 'Practitioner/doc-1', 'PractitionerRole/nurse-1', 'HealthcareService/hs-1'],
            array_map(static fn (array $p) => $p['actor']['reference'], $resource['participant']),
        );
        $this->assertSame(
            [ParticipationType::SUBJECT, ParticipationType::PRIMARY_PERFORMER, ParticipationType::ATTENDER, ParticipationType::LOCATION],
            array_map(static fn (array $p) => $p['type'][0]['coding'][0]['code'], $resource['participant']),
        );
        $this->assertSame('Nurse', $resource['participant'][2]['type'][0]['text']);
        $this->assertSame('needs-action', $resource['participant'][0]['status']);
    }

    public function test_output_round_trips_through_the_parser(): void
    {
        $resource = AppointmentBuilder::make()
            ->status(Appointment::STATUS_BOOKED)
            ->between(new \DateTimeImmutable('2026-11-20T09:00:00+11:00'), new \DateTimeImmutable('2026-11-20T09:30:00+11:00'))
            ->patient('Patient/p-1')
            ->primaryPerformer('doc-1')
            ->comment('Bring referral')
            ->containedSlot('Schedule/sch-1', 'temp-slot', reference: false)
            ->toArray();

        $parsed = Appointment::fromArray($resource);

        $this->assertArrayNotHasKey('slot', $resource);
        $this->assertSame('booked', $parsed->status);
        $this->assertSame('p-1', $parsed->participantId('Patient'));
        $this->assertSame('doc-1', $parsed->participantId('Practitioner', ParticipationType::PRIMARY_PERFORMER));
        $this->assertSame('sch-1', $parsed->scheduleId());
        $this->assertSame('Bring referral', $parsed->description);
    }

    public function test_requires_a_participant(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('at least one participant');

        AppointmentBuilder::make()->toArray();
    }

    public function test_requires_start_and_end_together(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('both be set');

        AppointmentBuilder::make()->patient('p')->start('2026-11-20T09:00:00Z')->toArray();
    }

    public function test_rejects_end_before_start(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        AppointmentBuilder::make()->patient('p')->between('2026-11-20T10:00:00Z', '2026-11-20T09:00:00Z')->toArray();
    }

    public function test_contained_slot_needs_times(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('contained Slot');

        AppointmentBuilder::make()->patient('p')->containedSlot('sch-1')->toArray();
    }

    public function test_without_times_or_slot_produces_minimal_resource(): void
    {
        $resource = AppointmentBuilder::make()->status('waitlist')->patient('p')->slot('s-1')->toArray();

        $this->assertSame(['resourceType', 'status', 'slot', 'participant'], array_keys($resource));
        $this->assertSame([['reference' => 'Slot/s-1']], $resource['slot']);
    }
}
