<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Resource;

use PrashantDhungana\Fhir\DataType\DateTime;

final class Attachment
{
    public function __construct(
        public readonly ?string $contentType,
        public readonly ?string $title,
        public readonly ?string $url,
        public readonly ?int $size,
        public readonly ?string $language,
        public readonly ?\DateTimeImmutable $creation,
        public readonly bool $hasInlineData,
    ) {}

    /**
     * @param  array<string, mixed>  $attachment
     */
    public static function fromArray(array $attachment): self
    {
        $contentType = ResourceGuard::string($attachment['contentType'] ?? null);

        return new self(
            contentType: $contentType === null ? null : strtolower($contentType),
            title: ResourceGuard::string($attachment['title'] ?? null),
            url: ResourceGuard::string($attachment['url'] ?? null),
            size: is_numeric($attachment['size'] ?? null) ? (int) $attachment['size'] : null,
            language: ResourceGuard::string($attachment['language'] ?? null),
            creation: DateTime::parse($attachment['creation'] ?? null),
            hasInlineData: ResourceGuard::string($attachment['data'] ?? null) !== null,
        );
    }

    /**
     * Decoded inline `data` from the original attachment array, if any.
     *
     * @param  array<string, mixed>  $attachment
     */
    public static function decodeData(array $attachment): ?string
    {
        $data = $attachment['data'] ?? null;
        if (! is_string($data) || $data === '') {
            return null;
        }

        $decoded = base64_decode($data, true);

        return $decoded === false ? null : $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'content_type' => $this->contentType,
            'title' => $this->title,
            'url' => $this->url,
            'size' => $this->size,
            'language' => $this->language,
            'creation' => $this->creation?->format(\DateTimeInterface::ATOM),
            'has_inline_data' => $this->hasInlineData,
        ];
    }
}
