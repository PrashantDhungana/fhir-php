<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Resource;

use PHPUnit\Framework\TestCase;
use PrashantDhungana\Fhir\Resource\AllergyIntolerance;
use PrashantDhungana\Fhir\Resource\Appointment;
use PrashantDhungana\Fhir\Resource\DocumentReference;
use PrashantDhungana\Fhir\Resource\ParticipationType;

final class ResourceParsingTest extends TestCase
{
    public function test_allergy_intolerance_full(): void
    {
        $allergy = AllergyIntolerance::fromArray([
            'resourceType' => 'AllergyIntolerance',
            'id' => 'al-1',
            'meta' => ['lastUpdated' => '2026-10-01T10:00:00.000+00:00'],
            'clinicalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical', 'code' => 'active']]],
            'verificationStatus' => ['coding' => [['code' => 'confirmed']]],
            'type' => 'allergy',
            'category' => ['medication'],
            'criticality' => 'high',
            'code' => ['coding' => [['system' => 'http://snomed.info/sct', 'code' => '764146007', 'display' => 'Penicillin']]],
            'patient' => ['reference' => 'Patient/p-1'],
            'recordedDate' => '2025-05-04',
            'reaction' => [[
                'manifestation' => [['text' => 'Hives'], ['coding' => [['display' => 'Wheeze']]]],
                'severity' => 'moderate',
                'description' => 'Rash within an hour',
            ]],
        ]);

        $this->assertSame('al-1', $allergy->id);
        $this->assertSame('Penicillin', $allergy->name);
        $this->assertSame('allergy', $allergy->type);
        $this->assertSame(['medication'], $allergy->categories);
        $this->assertSame('active', $allergy->clinicalStatus);
        $this->assertSame('confirmed', $allergy->verificationStatus);
        $this->assertSame('p-1', $allergy->patientId);
        $this->assertTrue($allergy->isActive());
        $this->assertSame(['Hives', 'Wheeze'], $allergy->reactions[0]->manifestations);
        $this->assertSame('moderate', $allergy->reactions[0]->severity);
        $this->assertSame('2026-10-01T10:00:00+00:00', $allergy->toArray()['last_updated']);
    }

    public function test_allergy_falls_back_to_reaction_substance_and_plain_status(): void
    {
        $allergy = AllergyIntolerance::fromArray([
            'resourceType' => 'AllergyIntolerance',
            'clinicalStatus' => 'resolved',
            'reaction' => [['substance' => ['text' => 'Latex'], 'manifestation' => []]],
        ]);

        $this->assertSame('Latex', $allergy->name);
        $this->assertSame('resolved', $allergy->clinicalStatus);
        $this->assertFalse($allergy->isActive());
        $this->assertNull($allergy->type);
        $this->assertNull($allergy->lastUpdated);
    }

    public function test_wrong_resource_type_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        AllergyIntolerance::fromArray(['resourceType' => 'Patient']);
    }

    public function test_document_reference(): void
    {
        $document = DocumentReference::fromArray([
            'resourceType' => 'DocumentReference',
            'id' => 'doc-1',
            'status' => 'current',
            'identifier' => [['system' => 'http://example.org/authoring-key', 'value' => 'MyApp~123']],
            'subject' => ['reference' => 'Patient/p-1'],
            'type' => ['text' => 'Referral letter'],
            'content' => [
                ['attachment' => ['contentType' => 'Application/PDF', 'title' => 'referral.pdf', 'size' => '2048']],
                ['attachment' => ['contentType' => 'image/png', 'data' => base64_encode('png')]],
            ],
        ]);

        $this->assertSame('doc-1', $document->id);
        $this->assertSame('MyApp~123', $document->identifier('http://example.org/authoring-key'));
        $this->assertSame('p-1', $document->subjectId('Patient'));
        $this->assertSame('Referral letter', $document->type);
        $this->assertSame('application/pdf', $document->primaryAttachment()?->contentType);
        $this->assertSame(2048, $document->primaryAttachment()?->size);
        $this->assertTrue($document->attachments[1]->hasInlineData);
        $this->assertSame('DocumentReference.content.attachment', DocumentReference::ATTACHMENT_PATH);
    }

    public function test_appointment(): void
    {
        $appointment = Appointment::fromArray([
            'resourceType' => 'Appointment',
            'id' => 'ap-1',
            'meta' => ['lastUpdated' => '2026-11-01T00:00:00Z'],
            'status' => 'booked',
            'identifier' => [['system' => 'http://example.org/authoring-key', 'value' => 'MyApp~abc']],
            'serviceType' => [[
                'coding' => [
                    ['system' => 'http://example.org/appointment-type', 'code' => '101', 'display' => 'Initial consult'],
                    ['system' => 'http://example.org/appointment-type-service-type', 'code' => '3'],
                ],
            ]],
            'start' => '2026-11-20T09:00:00+11:00',
            'end' => '2026-11-20T09:15:00+11:00',
            'minutesDuration' => 15,
            'comment' => 'Bring referral',
            'description' => 'ignored when comment present',
            'contained' => [['resourceType' => 'Slot', 'id' => 'slot-1', 'schedule' => ['reference' => 'Schedule/sch-1']]],
            'slot' => [['reference' => '#slot-1']],
            'participant' => [
                ['type' => [['coding' => [['system' => ParticipationType::SYSTEM, 'code' => 'ATND']]]], 'actor' => ['reference' => 'Practitioner/nurse-1']],
                ['type' => [['coding' => [['system' => ParticipationType::SYSTEM, 'code' => 'PPRF']], 'text' => 'primary performer']], 'actor' => ['reference' => 'Practitioner/doc-1'], 'status' => 'accepted'],
                ['actor' => ['reference' => 'Patient/p-1', 'display' => 'Jane Citizen']],
                ['actor' => ['reference' => 'HealthcareService/hs-1']],
            ],
        ]);

        $this->assertSame('booked', $appointment->status);
        $this->assertSame('2026-11-19T22:00:00+00:00', $appointment->start?->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
        $this->assertSame(15, $appointment->minutesDuration);
        $this->assertSame('Bring referral', $appointment->description);
        $this->assertSame('101', $appointment->serviceTypeCode());
        $this->assertSame('3', $appointment->serviceTypeCode('appointment-type-service-type', systemContains: true));
        $this->assertSame('Initial consult', $appointment->serviceTypeText());
        $this->assertSame('MyApp~abc', $appointment->identifier('http://example.org/authoring-key'));
        $this->assertSame('p-1', $appointment->participantId('Patient'));
        $this->assertSame('nurse-1', $appointment->participantId('Practitioner'));
        $this->assertSame('doc-1', $appointment->participantId('Practitioner', ParticipationType::PRIMARY_PERFORMER));
        $this->assertSame('hs-1', $appointment->participantId('HealthcareService'));
        $this->assertCount(2, $appointment->participantsOfType('Practitioner'));
        $this->assertSame('Schedule/sch-1', $appointment->scheduleReference());
        $this->assertSame('sch-1', $appointment->scheduleId());
        $this->assertSame(['#slot-1'], $appointment->slotReferences);
    }

    public function test_appointment_description_fallback_and_empty_resource(): void
    {
        $this->assertSame('Telehealth', Appointment::fromArray(['comment' => '  ', 'description' => 'Telehealth'])->description);

        $empty = Appointment::fromArray(['resourceType' => 'Appointment']);
        $this->assertNull($empty->description);
        $this->assertNull($empty->scheduleReference());
        $this->assertNull($empty->participantId('Patient'));
        $this->assertNull($empty->serviceTypeCode());
    }
}
