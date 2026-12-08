<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Resource;

use PrashantDhungana\Fhir\DataType\CodeableConcept;
use PrashantDhungana\Fhir\DataType\DateTime;
use PrashantDhungana\Fhir\DataType\Identifier;
use PrashantDhungana\Fhir\DataType\Reference;

/**
 * Flattened, read-only view of a FHIR R4 Appointment.
 *
 * Profile-specific extensions are not interpreted; read them from {@see $extensions}
 * with {@see \PrashantDhungana\Fhir\DataType\Extension}.
 */
final class Appointment
{
    public const STATUS_PROPOSED = 'proposed';

    public const STATUS_PENDING = 'pending';

    public const STATUS_BOOKED = 'booked';

    public const STATUS_ARRIVED = 'arrived';

    public const STATUS_FULFILLED = 'fulfilled';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_NOSHOW = 'noshow';

    public const STATUS_ENTERED_IN_ERROR = 'entered-in-error';

    public const STATUS_CHECKED_IN = 'checked-in';

    public const STATUS_WAITLIST = 'waitlist';

    /**
     * @param  list<array<string, mixed>>  $serviceTypes  CodeableConcepts
     * @param  list<AppointmentParticipant>  $participants
     * @param  list<array<string, mixed>>  $identifiers
     * @param  list<string>  $slotReferences
     * @param  list<array<string, mixed>>  $contained
     * @param  list<array<string, mixed>>  $extensions
     */
    public function __construct(
        public readonly ?string $id,
        public readonly ?string $status,
        public readonly ?\DateTimeImmutable $start,
        public readonly ?\DateTimeImmutable $end,
        public readonly ?int $minutesDuration,
        public readonly ?string $description,
        public readonly ?string $appointmentType,
        public readonly array $serviceTypes,
        public readonly array $participants,
        public readonly array $identifiers,
        public readonly array $slotReferences,
        public readonly array $contained,
        public readonly array $extensions,
        public readonly ?\DateTimeImmutable $lastUpdated,
    ) {}

    /**
     * @param  array<string, mixed>  $resource
     */
    public static function fromArray(array $resource): self
    {
        ResourceGuard::assertType($resource, 'Appointment');

        $participants = [];
        foreach ($resource['participant'] ?? [] as $participant) {
            if (is_array($participant)) {
                $participants[] = AppointmentParticipant::fromArray($participant);
            }
        }

        $slotReferences = [];
        foreach ($resource['slot'] ?? [] as $slot) {
            $reference = is_array($slot) ? ResourceGuard::string($slot['reference'] ?? null) : null;
            if ($reference !== null) {
                $slotReferences[] = $reference;
            }
        }

        $appointmentType = $resource['appointmentType'] ?? null;

        return new self(
            id: ResourceGuard::string($resource['id'] ?? null),
            status: ResourceGuard::string($resource['status'] ?? null),
            start: DateTime::parse($resource['start'] ?? null),
            end: DateTime::parse($resource['end'] ?? null),
            minutesDuration: is_numeric($resource['minutesDuration'] ?? null) ? (int) $resource['minutesDuration'] : null,
            // R4 has "comment"; some servers also (or only) send "description".
            description: ResourceGuard::string($resource['comment'] ?? null) ?? ResourceGuard::string($resource['description'] ?? null),
            appointmentType: is_array($appointmentType) ? CodeableConcept::text($appointmentType) : null,
            serviceTypes: array_values(array_filter((array) ($resource['serviceType'] ?? []), 'is_array')),
            participants: $participants,
            identifiers: array_values(array_filter((array) ($resource['identifier'] ?? []), 'is_array')),
            slotReferences: $slotReferences,
            contained: array_values(array_filter((array) ($resource['contained'] ?? []), 'is_array')),
            extensions: array_values(array_filter((array) ($resource['extension'] ?? []), 'is_array')),
            lastUpdated: DateTime::parse($resource['meta']['lastUpdated'] ?? null),
        );
    }

    /**
     * Participants whose actor is a given resource type ("Patient", "Practitioner", "Location"...).
     *
     * @return list<AppointmentParticipant>
     */
    public function participantsOfType(string $resourceType): array
    {
        return array_values(array_filter(
            $this->participants,
            static fn (AppointmentParticipant $p) => $p->actorType === $resourceType,
        ));
    }

    /**
     * Id of the first participant of a resource type, e.g. participantId('Patient').
     * Pass a participation code to narrow it, e.g. participantId('Practitioner', ParticipationType::PRIMARY_PERFORMER).
     */
    public function participantId(string $resourceType, ?string $participationCode = null): ?string
    {
        foreach ($this->participantsOfType($resourceType) as $participant) {
            if ($participationCode === null || $participant->hasType($participationCode)) {
                return $participant->actorId;
            }
        }

        return null;
    }

    public function serviceTypeCode(?string $system = null, bool $systemContains = false): ?string
    {
        foreach ($this->serviceTypes as $serviceType) {
            $code = CodeableConcept::code($serviceType, $system, $systemContains);
            if ($code !== null) {
                return $code;
            }
        }

        return null;
    }

    public function serviceTypeText(): ?string
    {
        return CodeableConcept::text($this->serviceTypes[0] ?? null);
    }

    public function identifier(string $system): ?string
    {
        return Identifier::value($this->identifiers, $system);
    }

    /**
     * Slots carried in `contained` (some servers require booking with an inline Slot).
     *
     * @return list<array<string, mixed>>
     */
    public function containedSlots(): array
    {
        return array_values(array_filter(
            $this->contained,
            static fn (array $resource) => ($resource['resourceType'] ?? null) === 'Slot',
        ));
    }

    /**
     * Schedule reference from the first contained Slot, e.g. "Schedule/abc".
     */
    public function scheduleReference(): ?string
    {
        foreach ($this->containedSlots() as $slot) {
            $reference = ResourceGuard::string($slot['schedule']['reference'] ?? null);
            if ($reference !== null) {
                return $reference;
            }
        }

        return null;
    }

    public function scheduleId(): ?string
    {
        return Reference::id($this->scheduleReference(), 'Schedule');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'start' => $this->start?->format(\DateTimeInterface::ATOM),
            'end' => $this->end?->format(\DateTimeInterface::ATOM),
            'minutes_duration' => $this->minutesDuration,
            'description' => $this->description,
            'appointment_type' => $this->appointmentType,
            'service_type_code' => $this->serviceTypeCode(),
            'service_type_text' => $this->serviceTypeText(),
            'participants' => array_map(static fn (AppointmentParticipant $p) => $p->toArray(), $this->participants),
            'identifiers' => $this->identifiers,
            'slot_references' => $this->slotReferences,
            'schedule_reference' => $this->scheduleReference(),
            'last_updated' => $this->lastUpdated?->format(\DateTimeInterface::ATOM),
        ];
    }
}
