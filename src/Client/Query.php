<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Client;

/**
 * Builds FHIR search query strings.
 *
 * Unlike http_build_query(), a list value repeats the parameter (FHIR "AND" semantics):
 *   ['status' => ['booked', 'arrived']]  =>  status=booked&status=arrived
 * Use a comma-separated string for "OR":
 *   ['status' => 'booked,arrived']       =>  status=booked,arrived
 *
 * Modifiers and chains in keys are kept readable: `service-type:code`, `_has:PractitionerRole:practitioner:role`.
 */
final class Query
{
    /**
     * @param  array<string, scalar|\DateTimeInterface|\Stringable|null|list<scalar|\DateTimeInterface|\Stringable|null>>  $params
     */
    public static function build(array $params): string
    {
        $pairs = [];

        foreach ($params as $key => $value) {
            $values = is_array($value) ? $value : [$value];

            foreach ($values as $single) {
                if ($single === null) {
                    continue;
                }

                $pairs[] = self::encode((string) $key).'='.self::encode(self::stringify($single));
            }
        }

        return implode('&', $pairs);
    }

    /**
     * Append a query string to a URL without touching the query the URL already has.
     */
    public static function append(string $url, string $query): string
    {
        if ($query === '') {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').$query;
    }

    private static function stringify(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::ATOM),
            default => (string) $value,
        };
    }

    private static function encode(string $value): string
    {
        // ":" "/" "," and "|" are legal in a query component (RFC 3986) and carry meaning in
        // FHIR search (modifiers, references, OR lists, system|code tokens). Keeping them literal
        // makes URLs readable and matches the spec's examples; everything else is percent-encoded.
        return strtr(rawurlencode($value), ['%3A' => ':', '%2F' => '/', '%2C' => ',', '%7C' => '|']);
    }
}
