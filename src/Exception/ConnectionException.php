<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Exception;

/**
 * The server could not be reached (DNS, TLS, timeout, connection refused...).
 */
final class ConnectionException extends FhirException
{
}
