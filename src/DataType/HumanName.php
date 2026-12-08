<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\DataType;

final class HumanName
{
    /**
     * First name entry with the given `use` (usual | official | temp | nickname | anonymous | old | maiden).
     *
     * @param  array<int, mixed>|null  $names  e.g. $patient['name']
     * @return array<string, mixed>|null
     */
    public static function find(?array $names, string $use): ?array
    {
        foreach ($names ?? [] as $name) {
            if (is_array($name) && ($name['use'] ?? null) === $use) {
                return $name;
            }
        }

        return null;
    }

    /**
     * The name to show: `official`, else `usual`, else the first entry.
     *
     * @param  array<int, mixed>|null  $names
     * @return array<string, mixed>|null
     */
    public static function primary(?array $names): ?array
    {
        foreach (['official', 'usual'] as $use) {
            $name = self::find($names, $use);
            if ($name !== null) {
                return $name;
            }
        }

        $first = $names[0] ?? null;

        return is_array($first) ? $first : null;
    }

    /**
     * Given names joined with spaces, or null when there are none.
     *
     * @param  array<string, mixed>|null  $name
     */
    public static function given(?array $name): ?string
    {
        $given = $name['given'] ?? [];
        if (! is_array($given)) {
            return null;
        }

        $parts = array_filter(array_map(static fn ($part) => trim((string) $part), $given), static fn ($part) => $part !== '');

        return $parts === [] ? null : implode(' ', $parts);
    }

    /**
     * @param  array<string, mixed>|null  $name
     */
    public static function family(?array $name): ?string
    {
        $family = trim((string) ($name['family'] ?? ''));

        return $family === '' ? null : $family;
    }

    /**
     * `text` when present, else "prefix given family suffix".
     *
     * @param  array<string, mixed>|null  $name
     */
    public static function full(?array $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $text = trim((string) ($name['text'] ?? ''));
        if ($text !== '') {
            return $text;
        }

        $parts = array_filter([
            implode(' ', array_map('strval', (array) ($name['prefix'] ?? []))),
            self::given($name),
            self::family($name),
            implode(' ', array_map('strval', (array) ($name['suffix'] ?? []))),
        ], static fn ($part) => $part !== null && trim($part) !== '');

        return $parts === [] ? null : implode(' ', array_map('trim', $parts));
    }
}
