<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Resource;

/**
 * @internal
 */
final class ResourceGuard
{
    /**
     * @param  array<string, mixed>  $resource
     */
    public static function assertType(array $resource, string $expected): void
    {
        $actual = $resource['resourceType'] ?? null;

        if ($actual !== null && $actual !== $expected) {
            throw new \InvalidArgumentException(sprintf('Expected a %s resource, got %s.', $expected, is_string($actual) ? $actual : gettype($actual)));
        }
    }

    public static function string(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
