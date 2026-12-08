<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\DataType;

final class CodeableConcept
{
    /**
     * Best human-readable label: `text`, else the first coding `display`, else the first coding `code`.
     *
     * @param  array<string, mixed>|null  $concept
     */
    public static function text(?array $concept): ?string
    {
        if ($concept === null) {
            return null;
        }

        $text = self::nonEmptyString($concept['text'] ?? null);
        if ($text !== null) {
            return $text;
        }

        foreach (self::codings($concept) as $coding) {
            $display = self::nonEmptyString($coding['display'] ?? null);
            if ($display !== null) {
                return $display;
            }
        }

        foreach (self::codings($concept) as $coding) {
            $code = self::nonEmptyString($coding['code'] ?? null);
            if ($code !== null) {
                return $code;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $concept
     * @return list<array<string, mixed>>
     */
    public static function codings(?array $concept): array
    {
        $codings = $concept['coding'] ?? [];

        return is_array($codings) ? array_values(array_filter($codings, 'is_array')) : [];
    }

    /**
     * First coding, optionally from a given system. A system is matched exactly, or by
     * substring when `$systemContains` is true (handy when servers vary the base URL).
     *
     * @param  array<string, mixed>|null  $concept
     * @return array<string, mixed>|null
     */
    public static function coding(?array $concept, ?string $system = null, bool $systemContains = false): ?array
    {
        foreach (self::codings($concept) as $coding) {
            if ($system === null) {
                return $coding;
            }

            $codingSystem = (string) ($coding['system'] ?? '');
            if ($systemContains ? str_contains($codingSystem, $system) : $codingSystem === $system) {
                return $coding;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $concept
     */
    public static function code(?array $concept, ?string $system = null, bool $systemContains = false): ?string
    {
        $code = self::coding($concept, $system, $systemContains)['code'] ?? null;

        return is_scalar($code) && (string) $code !== '' ? (string) $code : null;
    }

    /**
     * @param  array<string, mixed>|null  $concept
     */
    public static function hasCode(?array $concept, string $system, string $code): bool
    {
        foreach (self::codings($concept) as $coding) {
            if (($coding['system'] ?? null) === $system && (string) ($coding['code'] ?? '') === $code) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public static function make(string $system, string $code, ?string $display = null, ?string $text = null): array
    {
        $coding = ['system' => $system, 'code' => $code];
        if ($display !== null) {
            $coding['display'] = $display;
        }

        $concept = ['coding' => [$coding]];
        if ($text !== null) {
            $concept['text'] = $text;
        }

        return $concept;
    }

    private static function nonEmptyString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
