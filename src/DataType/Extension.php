<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\DataType;

final class Extension
{
    /**
     * Extensions whose url equals `$url` (or contains it when `$urlContains` is true).
     *
     * @param  array<int, mixed>|null  $extensions  e.g. $resource['extension']
     * @return list<array<string, mixed>>
     */
    public static function all(?array $extensions, string $url, bool $urlContains = false): array
    {
        $found = [];

        foreach ($extensions ?? [] as $extension) {
            if (! is_array($extension)) {
                continue;
            }

            $extensionUrl = (string) ($extension['url'] ?? '');
            if ($urlContains ? str_contains($extensionUrl, $url) : $extensionUrl === $url) {
                $found[] = $extension;
            }
        }

        return $found;
    }

    /**
     * @param  array<int, mixed>|null  $extensions
     * @return array<string, mixed>|null
     */
    public static function find(?array $extensions, string $url, bool $urlContains = false): ?array
    {
        return self::all($extensions, $url, $urlContains)[0] ?? null;
    }

    /**
     * The `value[x]` of an extension, whatever its type (valueCode, valuePeriod, valueString...).
     *
     * @param  array<string, mixed>|null  $extension
     */
    public static function value(?array $extension): mixed
    {
        foreach ($extension ?? [] as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'value')) {
                return $value;
            }
        }

        return null;
    }
}
