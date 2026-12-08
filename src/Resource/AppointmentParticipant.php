<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Resource;

use PrashantDhungana\Fhir\DataType\CodeableConcept;
use PrashantDhungana\Fhir\DataType\Reference;

final class AppointmentParticipant
{
    /**
     * @param  list<string>  $typeCodes  e.g. ["PPRF"]
     */
    public function __construct(
        public readonly ?string $reference,
        public readonly ?string $actorType,
        public readonly ?string $actorId,
        public readonly ?string $display,
        public readonly array $typeCodes,
        public readonly ?string $typeText,
        public readonly ?string $status,
        public readonly ?string $required,
    ) {}

    /**
     * @param  array<string, mixed>  $participant
     */
    public static function fromArray(array $participant): self
    {
        $actor = is_array($participant['actor'] ?? null) ? $participant['actor'] : [];
        $reference = ResourceGuard::string($actor['reference'] ?? null);

        $typeCodes = [];
        $typeText = null;
        foreach ($participant['type'] ?? [] as $type) {
            if (! is_array($type)) {
                continue;
            }

            foreach (CodeableConcept::codings($type) as $coding) {
                $code = ResourceGuard::string($coding['code'] ?? null);
                if ($code !== null) {
                    $typeCodes[] = $code;
                }
            }

            $typeText ??= CodeableConcept::text($type);
        }

        return new self(
            reference: $reference,
            actorType: Reference::type($reference),
            actorId: Reference::id($reference),
            display: ResourceGuard::string($actor['display'] ?? null),
            typeCodes: $typeCodes,
            typeText: $typeText,
            status: ResourceGuard::string($participant['status'] ?? null),
            required: ResourceGuard::string($participant['required'] ?? null),
        );
    }

    public function hasType(string $code): bool
    {
        return in_array($code, $this->typeCodes, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'reference' => $this->reference,
            'actor_type' => $this->actorType,
            'actor_id' => $this->actorId,
            'display' => $this->display,
            'type_codes' => $this->typeCodes,
            'type_text' => $this->typeText,
            'status' => $this->status,
            'required' => $this->required,
        ];
    }
}
