<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Exception;

/**
 * The resource changed on the server since you read it (If-Match did not match).
 *
 * FHIR says servers answer 412 Precondition Failed; some (e.g. HAPI) use 409 Conflict.
 * Both are mapped to this exception when the request carried an If-Match header.
 * Re-read the resource, re-apply your change and try again, or use FhirClient::modify().
 */
final class VersionConflictException extends RequestException
{
}
