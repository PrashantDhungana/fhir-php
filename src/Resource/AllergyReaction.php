<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Resource;

use PrashantDhungana\Fhir\DataType\CodeableConcept;
use PrashantDhungana\Fhir\DataType\DateTime;

final class AllergyReaction
{
    /**
     * @param  list<string>  $manifestations
     */
    public function __construct(
        public readonly ?string $substance,
        public readonly array $manifestations,
        public readonly ?string $description,
        public readonly ?string $severity,
        public readonly ?\DateTimeImmutable $onset,
    ) {}

    /**
     * @param  array<string, mixed>  $reaction
     */
    public static function fromArray(array $reaction): self
    {
        $manifestations = [];
        foreach ($reaction['manifestation'] ?? [] as $manifestation) {
            $text = is_array($manifestation) ? CodeableConcept::text($manifestation) : null;
            if ($text !== null) {
                $manifestations[] = $text;
            }
        }

        $substance = $reaction['substance'] ?? null;

        return new self(
            substance: is_array($substance) ? CodeableConcept::text($substance) : null,
            manifestations: $manifestations,
            description: ResourceGuard::string($reaction['description'] ?? null),
            severity: ResourceGuard::string($reaction['severity'] ?? null),
            onset: DateTime::parse($reaction['onset'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'substance' => $this->substance,
            'manifestations' => $this->manifestations,
            'description' => $this->description,
            'severity' => $this->severity,
            'onset' => $this->onset?->format(\DateTimeInterface::ATOM),
        ];
    }
}
