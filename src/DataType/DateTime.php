<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\DataType;

final class DateTime
{
    /**
     * FHIR `dateTime` with seconds and an explicit offset, e.g. "2026-11-16T09:30:00+11:00".
     * Pass a timezone to express the instant in that zone (some servers display the offset
     * they receive); strings are parsed as UTC unless they carry their own offset.
     */
    public static function toFhir(\DateTimeInterface|string $value, \DateTimeZone|string|null $timezone = null): string
    {
        $dateTime = self::toImmutable($value);

        if ($timezone !== null) {
            $dateTime = $dateTime->setTimezone(is_string($timezone) ? new \DateTimeZone($timezone) : $timezone);
        }

        return $dateTime->format('Y-m-d\TH:i:sP');
    }

    /**
     * FHIR `instant` in UTC with milliseconds, e.g. "2026-11-16T09:30:00.000Z".
     */
    public static function toInstant(\DateTimeInterface|string $value): string
    {
        return self::toImmutable($value)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * Search value for "updated since", e.g. ['_lastUpdated' => DateTime::after($lastSync)].
     */
    public static function after(\DateTimeInterface $value): string
    {
        return 'gt'.self::toImmutable($value)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * Search value with any FHIR prefix: eq, ne, gt, lt, ge, le, sa, eb, ap.
     */
    public static function prefixed(string $prefix, \DateTimeInterface $value): string
    {
        return $prefix.self::toImmutable($value)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * Parse a FHIR date/dateTime/instant. Returns null for empty or invalid input.
     */
    public static function parse(mixed $value): ?\DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
    }

    private static function toImmutable(\DateTimeInterface|string $value): \DateTimeImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }

        $parsed = self::parse($value);
        if ($parsed === null) {
            throw new \InvalidArgumentException("Not a valid date/time: {$value}");
        }

        return $parsed;
    }
}
