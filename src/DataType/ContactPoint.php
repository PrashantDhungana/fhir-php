<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\DataType;

final class ContactPoint
{
    public const PHONE = 'phone';

    public const EMAIL = 'email';

    public const SMS = 'sms';

    /**
     * First non-empty value for a telecom system, optionally with a given `use`
     * (home | work | temp | old | mobile). Entries with a `period.end` in the past are skipped.
     *
     * @param  array<int, mixed>|null  $telecom  e.g. $patient['telecom']
     */
    public static function value(?array $telecom, string $system, ?string $use = null, ?\DateTimeInterface $now = null): ?string
    {
        $now ??= new \DateTimeImmutable();

        foreach ($telecom ?? [] as $contact) {
            if (! is_array($contact) || ($contact['system'] ?? null) !== $system) {
                continue;
            }

            if ($use !== null && ($contact['use'] ?? null) !== $use) {
                continue;
            }

            $end = DateTime::parse($contact['period']['end'] ?? null);
            if ($end !== null && $end < $now) {
                continue;
            }

            $value = trim((string) ($contact['value'] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Email in lower case, the way most apps match users.
     *
     * @param  array<int, mixed>|null  $telecom
     */
    public static function email(?array $telecom): ?string
    {
        $email = self::value($telecom, self::EMAIL);

        return $email === null ? null : strtolower($email);
    }

    /**
     * @return array<string, string>
     */
    public static function make(string $system, string $value, ?string $use = null): array
    {
        $contact = ['system' => $system, 'value' => $value];
        if ($use !== null) {
            $contact['use'] = $use;
        }

        return $contact;
    }
}
