<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Client;

/**
 * FHIR version-aware ETags: a resource with meta.versionId "3" has the ETag W/"3".
 */
final class ETag
{
    public static function fromVersionId(string $versionId): string
    {
        return 'W/"'.$versionId.'"';
    }

    /**
     * Accepts W/"3", "3" or a bare 3 and returns "3".
     */
    public static function toVersionId(string $etag): ?string
    {
        $etag = trim($etag);
        if ($etag === '') {
            return null;
        }

        if (str_starts_with($etag, 'W/')) {
            $etag = substr($etag, 2);
        }

        $versionId = trim($etag, '"');

        return $versionId === '' ? null : $versionId;
    }

    /**
     * Normalise either a versionId or an ETag into an If-Match header value.
     */
    public static function normalise(string $versionIdOrEtag): string
    {
        $value = trim($versionIdOrEtag);

        return str_starts_with($value, 'W/') || str_starts_with($value, '"')
            ? $value
            : self::fromVersionId($value);
    }

    /**
     * meta.versionId of a resource, if the server sent one.
     *
     * @param  array<string, mixed>  $resource
     */
    public static function versionIdOf(array $resource): ?string
    {
        $versionId = $resource['meta']['versionId'] ?? null;

        return is_scalar($versionId) && (string) $versionId !== '' ? (string) $versionId : null;
    }
}
