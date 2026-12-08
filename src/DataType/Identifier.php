<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\DataType;

final class Identifier
{
    /**
     * Value of the first identifier with the given system.
     *
     * @param  array<int, mixed>|null  $identifiers  e.g. $patient['identifier']
     */
    public static function value(?array $identifiers, string $system): ?string
    {
        foreach ($identifiers ?? [] as $identifier) {
            if (is_array($identifier) && ($identifier['system'] ?? null) === $system) {
                return self::valueOf($identifier);
            }
        }

        return null;
    }

    /**
     * Value of the first identifier whose `type` has the given code (e.g. "MR", "MC").
     *
     * @param  array<int, mixed>|null  $identifiers
     */
    public static function valueByType(?array $identifiers, string $typeCode, ?string $typeSystem = null): ?string
    {
        foreach ($identifiers ?? [] as $identifier) {
            if (! is_array($identifier)) {
                continue;
            }

            foreach (CodeableConcept::codings($identifier['type'] ?? null) as $coding) {
                if ((string) ($coding['code'] ?? '') !== $typeCode) {
                    continue;
                }

                if ($typeSystem !== null && ($coding['system'] ?? null) !== $typeSystem) {
                    continue;
                }

                return self::valueOf($identifier);
            }
        }

        return null;
    }

    /**
     * @return array{system: string, value: string}
     */
    public static function make(string $system, string $value): array
    {
        return ['system' => $system, 'value' => $value];
    }

    /**
     * @param  array<string, mixed>  $identifier
     */
    private static function valueOf(array $identifier): ?string
    {
        $value = $identifier['value'] ?? null;

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
