<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\DataType;

/**
 * Helpers for FHIR Reference strings such as "Patient/123", "Patient/123/_history/2",
 * "https://server/fhir/Patient/123" and contained references "#slot-1".
 */
final class Reference
{
    /**
     * The logical id in a reference, optionally only when it points at `$resourceType`.
     * Accepts a Reference element (array with "reference") or the string itself.
     * Returns null for contained ("#id") references.
     *
     * @param  array<string, mixed>|string|null  $reference
     */
    public static function id(array|string|null $reference, ?string $resourceType = null): ?string
    {
        $parsed = self::parse($reference);
        if ($parsed === null) {
            return null;
        }

        if ($resourceType !== null && $parsed['type'] !== $resourceType) {
            return null;
        }

        return $parsed['id'];
    }

    /**
     * @param  array<string, mixed>|string|null  $reference
     */
    public static function type(array|string|null $reference): ?string
    {
        return self::parse($reference)['type'] ?? null;
    }

    /**
     * "Type/id" from either a bare id or something already prefixed.
     *   make('Schedule', 'abc')          => "Schedule/abc"
     *   make('Schedule', 'Schedule/abc') => "Schedule/abc"
     * Placeholder ("urn:uuid:..."), contained ("#id") and absolute references are returned as-is.
     */
    public static function make(string $resourceType, string $idOrReference): string
    {
        if (preg_match('#^(urn:|\#|https?://)#i', $idOrReference) === 1) {
            return $idOrReference;
        }

        $prefix = $resourceType.'/';

        return str_starts_with($idOrReference, $prefix) ? $idOrReference : $prefix.$idOrReference;
    }

    /**
     * True for references to a resource in the same resource's `contained` array.
     *
     * @param  array<string, mixed>|string|null  $reference
     */
    public static function isContained(array|string|null $reference): bool
    {
        $value = self::stringOf($reference);

        return $value !== null && str_starts_with($value, '#');
    }

    /**
     * @param  array<string, mixed>|string|null  $reference
     * @return array{type: string, id: string}|null
     */
    public static function parse(array|string|null $reference): ?array
    {
        $value = self::stringOf($reference);
        if ($value === null || str_starts_with($value, '#')) {
            return null;
        }

        $path = parse_url($value, PHP_URL_PATH);
        $path = is_string($path) ? $path : $value;
        $path = (string) preg_replace('#/_history/[^/]+/?$#', '', $path);

        if (preg_match('#(?:^|/)([A-Z][A-Za-z]+)/([A-Za-z0-9\-.]{1,64})/?$#', $path, $m) !== 1) {
            return null;
        }

        return ['type' => $m[1], 'id' => $m[2]];
    }

    /**
     * @param  array<string, mixed>|string|null  $reference
     */
    private static function stringOf(array|string|null $reference): ?string
    {
        if (is_array($reference)) {
            $reference = $reference['reference'] ?? null;
        }

        return is_string($reference) && trim($reference) !== '' ? trim($reference) : null;
    }
}
