<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Auth;

/**
 * Use a token you already have (tests, SMART launch, tokens issued elsewhere).
 */
final class StaticTokenProvider implements AccessTokenProvider
{
    public function __construct(
        #[\SensitiveParameter] private readonly string $token,
    ) {}

    public function getAccessToken(): string
    {
        return $this->token;
    }

    public function invalidate(): void
    {
        // Nothing to refresh.
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['token' => '[redacted]'];
    }
}
