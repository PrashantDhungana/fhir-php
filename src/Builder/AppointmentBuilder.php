<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Builder;

use PrashantDhungana\Fhir\DataType\DateTime;
use PrashantDhungana\Fhir\DataType\Identifier;
use PrashantDhungana\Fhir\DataType\Reference;
use PrashantDhungana\Fhir\Resource\Appointment;
use PrashantDhungana\Fhir\Resource\ParticipationType;

/**
 * Fluent builder for a FHIR R4 Appointment, returned as a plain array ready to POST/PUT.
 *
 *     $appointment = AppointmentBuilder::make()
 *         ->status('proposed')
 *         ->between('2026-11-20T09:00:00Z', '2026-11-20T09:15:00Z')
 *         ->inTimezone('Australia/Sydney')
 *         ->patient('123')
 *         ->primaryPerformer('456')
 *         ->location('HealthcareService/789')
 *         ->serviceType('http://example.org/appointment-type', '101', 'Initial consult')
 *         ->containedSlot('Schedule/abc')
 *         ->toArray();
 *
 * Bare ids are turned into references for the obvious type (patient('123') => "Patient/123").
 */
final class AppointmentBuilder
{
    private ?string $id = null;

    private string $status = Appointment::STATUS_PROPOSED;

    private \DateTimeInterface|string|null $start = null;

    private \DateTimeInterface|string|null $end = null;

    private ?\DateTimeZone $timezone = null;

    private ?int $minutesDuration = null;

    private ?string $comment = null;

    private ?string $description = null;

    /** @var list<array<string, mixed>> */
    private array $serviceTypes = [];

    /** @var array<string, mixed>|null */
    private ?array $appointmentType = null;

    /** @var list<array<string, mixed>> */
    private array $participants = [];

    /** @var list<array<string, string>> */
    private array $identifiers = [];

    /** @var list<array<string, mixed>> */
    private array $extensions = [];

    /** @var array{schedule: string, id: string, status: string, reference: bool}|null */
    private ?array $containedSlot = null;

    /** @var list<string> */
    private array $slotReferences = [];

    public static function make(): self
    {
        return new self();
    }

    public function id(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function status(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function start(\DateTimeInterface|string $start): self
    {
        $this->start = $start;

        return $this;
    }

    public function end(\DateTimeInterface|string $end): self
    {
        $this->end = $end;

        return $this;
    }

    public function between(\DateTimeInterface|string $start, \DateTimeInterface|string $end): self
    {
        return $this->start($start)->end($end);
    }

    /**
     * Express start/end with this zone's offset (the instant is unchanged).
     * Useful for servers that display whatever offset they are given.
     */
    public function inTimezone(\DateTimeZone|string $timezone): self
    {
        $this->timezone = is_string($timezone) ? new \DateTimeZone($timezone) : $timezone;

        return $this;
    }

    public function minutesDuration(int $minutes): self
    {
        $this->minutesDuration = $minutes;

        return $this;
    }

    /**
     * R4 `comment`.
     */
    public function comment(string $comment): self
    {
        $this->comment = $comment;

        return $this;
    }

    /**
     * R4 `description` (short summary shown in lists).
     */
    public function description(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Add a `serviceType` with one coding. Each call adds another serviceType entry.
     */
    public function serviceType(string $system, string $code, ?string $display = null, ?string $text = null): self
    {
        $coding = array_filter(['system' => $system, 'code' => $code, 'display' => $display], static fn ($v) => $v !== null);
        $concept = ['coding' => [$coding]];
        if ($text !== null) {
            $concept['text'] = $text;
        }

        $this->serviceTypes[] = $concept;

        return $this;
    }

    /**
     * Add a `serviceType` CodeableConcept as-is (for several codings in one concept).
     *
     * @param  array<string, mixed>  $concept
     */
    public function serviceTypeConcept(array $concept): self
    {
        $this->serviceTypes[] = $concept;

        return $this;
    }

    public function appointmentType(string $system, string $code, ?string $display = null): self
    {
        $this->appointmentType = ['coding' => [array_filter(['system' => $system, 'code' => $code, 'display' => $display], static fn ($v) => $v !== null)]];

        return $this;
    }

    public function identifier(string $system, string $value): self
    {
        $this->identifiers[] = Identifier::make($system, $value);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $extension
     */
    public function extension(array $extension): self
    {
        $this->extensions[] = $extension;

        return $this;
    }

    /**
     * Add any participant.
     *
     * @param  string|null  $participationCode  A {@see ParticipationType} code
     */
    public function participant(
        string $reference,
        ?string $participationCode = null,
        ?string $typeText = null,
        string $status = 'needs-action',
        ?string $required = null,
        ?string $display = null,
    ): self {
        $participant = [];

        if ($participationCode !== null || $typeText !== null) {
            $type = [];
            if ($participationCode !== null) {
                $type['coding'] = [['system' => ParticipationType::SYSTEM, 'code' => $participationCode]];
            }
            if ($typeText !== null) {
                $type['text'] = $typeText;
            }
            $participant['type'] = [$type];
        }

        $actor = ['reference' => $reference];
        if ($display !== null) {
            $actor['display'] = $display;
        }

        $participant['actor'] = $actor;
        if ($required !== null) {
            $participant['required'] = $required;
        }
        $participant['status'] = $status;

        $this->participants[] = $participant;

        return $this;
    }

    public function patient(string $idOrReference, string $status = 'needs-action'): self
    {
        return $this->participant(Reference::make('Patient', $idOrReference), ParticipationType::SUBJECT, 'subject', $status);
    }

    /**
     * Main clinician. A bare id becomes "Practitioner/{id}"; pass "PractitionerRole/x" to use a role.
     */
    public function primaryPerformer(string $idOrReference, string $status = 'needs-action'): self
    {
        return $this->participant($this->practitionerReference($idOrReference), ParticipationType::PRIMARY_PERFORMER, 'primary performer', $status);
    }

    public function attender(string $idOrReference, string $typeText = 'attender', string $status = 'needs-action'): self
    {
        return $this->participant($this->practitionerReference($idOrReference), ParticipationType::ATTENDER, $typeText, $status);
    }

    /**
     * Where it happens. A bare id becomes "Location/{id}"; pass "HealthcareService/x" for a service.
     */
    public function location(string $idOrReference, string $status = 'needs-action'): self
    {
        $reference = str_contains($idOrReference, '/') ? $idOrReference : Reference::make('Location', $idOrReference);

        return $this->participant($reference, ParticipationType::LOCATION, 'location', $status);
    }

    /**
     * Reference an existing Slot ("Slot/123").
     */
    public function slot(string $idOrReference): self
    {
        $this->slotReferences[] = Reference::make('Slot', $idOrReference);

        return $this;
    }

    /**
     * Include an inline Slot built from the appointment's start/end (some servers require this
     * on create instead of a reference to a persisted Slot).
     *
     * @param  bool  $reference  Also add slot[] => "#{$slotId}"
     */
    public function containedSlot(string $schedule, string $slotId = 'slot-1', string $status = 'free', bool $reference = true): self
    {
        $this->containedSlot = [
            'schedule' => Reference::make('Schedule', $schedule),
            'id' => $slotId,
            'status' => $status,
            'reference' => $reference,
        ];

        return $this;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \InvalidArgumentException when the result would break FHIR R4 Appointment rules
     */
    public function toArray(): array
    {
        if ($this->participants === []) {
            throw new \InvalidArgumentException('An Appointment needs at least one participant.');
        }

        if (($this->start === null) !== ($this->end === null)) {
            // Invariant app-2: either start and end are both specified, or neither.
            throw new \InvalidArgumentException('Appointment start and end must both be set, or neither.');
        }

        $start = $this->start === null ? null : DateTime::toFhir($this->start, $this->timezone);
        $end = $this->end === null ? null : DateTime::toFhir($this->end, $this->timezone);

        if ($start !== null && $end !== null && DateTime::parse($end) < DateTime::parse($start)) {
            throw new \InvalidArgumentException('Appointment end is before start.');
        }

        $resource = ['resourceType' => 'Appointment'];

        if ($this->id !== null) {
            $resource['id'] = $this->id;
        }

        if ($this->extensions !== []) {
            $resource['extension'] = $this->extensions;
        }

        if ($this->identifiers !== []) {
            $resource['identifier'] = $this->identifiers;
        }

        $resource['status'] = $this->status;

        if ($this->containedSlot !== null) {
            if ($start === null) {
                throw new \InvalidArgumentException('A contained Slot needs the appointment start and end.');
            }

            $resource['contained'] = [[
                'resourceType' => 'Slot',
                'id' => $this->containedSlot['id'],
                'schedule' => ['reference' => $this->containedSlot['schedule']],
                'status' => $this->containedSlot['status'],
                'start' => $start,
                'end' => $end,
            ]];
        }

        if ($this->serviceTypes !== []) {
            $resource['serviceType'] = $this->serviceTypes;
        }

        if ($this->appointmentType !== null) {
            $resource['appointmentType'] = $this->appointmentType;
        }

        if ($this->description !== null) {
            $resource['description'] = $this->description;
        }

        if ($start !== null) {
            $resource['start'] = $start;
            $resource['end'] = $end;
        }

        if ($this->minutesDuration !== null) {
            $resource['minutesDuration'] = $this->minutesDuration;
        }

        $slots = array_map(static fn (string $ref) => ['reference' => $ref], $this->slotReferences);
        if ($this->containedSlot !== null && $this->containedSlot['reference']) {
            $slots[] = ['reference' => '#'.$this->containedSlot['id']];
        }
        if ($slots !== []) {
            $resource['slot'] = $slots;
        }

        if ($this->comment !== null) {
            $resource['comment'] = $this->comment;
        }

        $resource['participant'] = $this->participants;

        return $resource;
    }

    private function practitionerReference(string $idOrReference): string
    {
        return str_contains($idOrReference, '/') ? $idOrReference : Reference::make('Practitioner', $idOrReference);
    }
}
