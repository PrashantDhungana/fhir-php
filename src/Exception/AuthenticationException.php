<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Exception;

/**
 * An access token could not be obtained. The message never contains the client secret.
 */
final class AuthenticationException extends FhirException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }
}
