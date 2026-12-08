<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Resource;

use PrashantDhungana\Fhir\DataType\CodeableConcept;
use PrashantDhungana\Fhir\DataType\DateTime;
use PrashantDhungana\Fhir\DataType\Identifier;
use PrashantDhungana\Fhir\DataType\Reference;

/**
 * Flattened, read-only view of a FHIR R4 DocumentReference.
 */
final class DocumentReference
{
    /** The `path` to pass to $binary-access-read / $binary-access-write for the first attachment. */
    public const ATTACHMENT_PATH = 'DocumentReference.content.attachment';

    /**
     * @param  list<array<string, mixed>>  $identifiers
     * @param  list<Attachment>  $attachments
     */
    public function __construct(
        public readonly ?string $id,
        public readonly ?string $status,
        public readonly ?string $type,
        public readonly ?string $description,
        public readonly ?string $subjectReference,
        public readonly ?\DateTimeImmutable $date,
        public readonly ?\DateTimeImmutable $lastUpdated,
        public readonly array $identifiers,
        public readonly array $attachments,
    ) {}

    /**
     * @param  array<string, mixed>  $resource
     */
    public static function fromArray(array $resource): self
    {
        ResourceGuard::assertType($resource, 'DocumentReference');

        $attachments = [];
        foreach ($resource['content'] ?? [] as $content) {
            if (is_array($content) && is_array($content['attachment'] ?? null)) {
                $attachments[] = Attachment::fromArray($content['attachment']);
            }
        }

        $type = $resource['type'] ?? null;
        $subject = $resource['subject']['reference'] ?? null;

        return new self(
            id: ResourceGuard::string($resource['id'] ?? null),
            status: ResourceGuard::string($resource['status'] ?? null),
            type: is_array($type) ? CodeableConcept::text($type) : null,
            description: ResourceGuard::string($resource['description'] ?? null),
            subjectReference: ResourceGuard::string($subject),
            date: DateTime::parse($resource['date'] ?? null),
            lastUpdated: DateTime::parse($resource['meta']['lastUpdated'] ?? null),
            identifiers: array_values(array_filter((array) ($resource['identifier'] ?? []), 'is_array')),
            attachments: $attachments,
        );
    }

    public function primaryAttachment(): ?Attachment
    {
        return $this->attachments[0] ?? null;
    }

    public function identifier(string $system): ?string
    {
        return Identifier::value($this->identifiers, $system);
    }

    public function subjectId(?string $resourceType = null): ?string
    {
        return Reference::id($this->subjectReference, $resourceType);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'type' => $this->type,
            'description' => $this->description,
            'subject_reference' => $this->subjectReference,
            'date' => $this->date?->format(\DateTimeInterface::ATOM),
            'last_updated' => $this->lastUpdated?->format(\DateTimeInterface::ATOM),
            'identifiers' => $this->identifiers,
            'attachments' => array_map(static fn (Attachment $a) => $a->toArray(), $this->attachments),
        ];
    }
}
