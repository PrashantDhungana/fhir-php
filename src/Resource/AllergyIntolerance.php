<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Resource;

use PrashantDhungana\Fhir\DataType\CodeableConcept;
use PrashantDhungana\Fhir\DataType\DateTime;
use PrashantDhungana\Fhir\DataType\Reference;

/**
 * Flattened, read-only view of a FHIR R4 AllergyIntolerance.
 *
 * Only fields that are present are filled; absent optional elements are null or empty.
 * Codes are returned as the server sent them (lower-case FHIR codes) so the app decides
 * how to display them.
 */
final class AllergyIntolerance
{
    /**
     * @param  list<string>  $categories  food | medication | environment | biologic
     * @param  list<AllergyReaction>  $reactions
     */
    public function __construct(
        public readonly ?string $id,
        public readonly ?string $name,
        public readonly ?string $type,
        public readonly array $categories,
        public readonly ?string $criticality,
        public readonly ?string $clinicalStatus,
        public readonly ?string $verificationStatus,
        public readonly ?string $patientId,
        public readonly ?\DateTimeImmutable $recordedDate,
        public readonly ?\DateTimeImmutable $lastUpdated,
        public readonly array $reactions,
    ) {}

    /**
     * @param  array<string, mixed>  $resource
     */
    public static function fromArray(array $resource): self
    {
        ResourceGuard::assertType($resource, 'AllergyIntolerance');

        $reactions = [];
        foreach ($resource['reaction'] ?? [] as $reaction) {
            if (is_array($reaction)) {
                $reactions[] = AllergyReaction::fromArray($reaction);
            }
        }

        $categories = array_values(array_filter(
            array_map(static fn ($category) => ResourceGuard::string($category), (array) ($resource['category'] ?? [])),
            static fn ($category) => $category !== null,
        ));

        return new self(
            id: ResourceGuard::string($resource['id'] ?? null),
            name: self::allergenName($resource, $reactions),
            type: ResourceGuard::string($resource['type'] ?? null),
            categories: $categories,
            criticality: ResourceGuard::string($resource['criticality'] ?? null),
            clinicalStatus: self::statusCode($resource['clinicalStatus'] ?? null),
            verificationStatus: self::statusCode($resource['verificationStatus'] ?? null),
            patientId: Reference::id($resource['patient'] ?? null, 'Patient'),
            recordedDate: DateTime::parse($resource['recordedDate'] ?? null),
            lastUpdated: DateTime::parse($resource['meta']['lastUpdated'] ?? null),
            reactions: $reactions,
        );
    }

    public function isActive(): bool
    {
        // FHIR: clinicalStatus may be absent when verificationStatus is entered-in-error.
        return $this->clinicalStatus === null
            ? $this->verificationStatus !== 'entered-in-error'
            : $this->clinicalStatus === 'active';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'categories' => $this->categories,
            'criticality' => $this->criticality,
            'clinical_status' => $this->clinicalStatus,
            'verification_status' => $this->verificationStatus,
            'patient_id' => $this->patientId,
            'recorded_date' => $this->recordedDate?->format(\DateTimeInterface::ATOM),
            'last_updated' => $this->lastUpdated?->format(\DateTimeInterface::ATOM),
            'reactions' => array_map(static fn (AllergyReaction $r) => $r->toArray(), $this->reactions),
        ];
    }

    /**
     * `code` is the allergen; fall back to the first reaction's substance when it is missing.
     *
     * @param  array<string, mixed>  $resource
     * @param  list<AllergyReaction>  $reactions
     */
    private static function allergenName(array $resource, array $reactions): ?string
    {
        $code = $resource['code'] ?? null;
        if (is_array($code)) {
            $text = CodeableConcept::text($code);
            if ($text !== null) {
                return $text;
            }
        }

        return $reactions[0]->substance ?? null;
    }

    /**
     * R4 uses a CodeableConcept; older servers send a plain code string. Accept both.
     */
    private static function statusCode(mixed $status): ?string
    {
        if (is_string($status)) {
            return ResourceGuard::string($status);
        }

        if (is_array($status)) {
            return CodeableConcept::code($status) ?? CodeableConcept::text($status);
        }

        return null;
    }
}
