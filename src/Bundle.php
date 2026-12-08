<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir;

/**
 * Helpers for reading FHIR Bundle resources (search results, history, batch responses).
 */
final class Bundle
{
    /**
     * @param  array<string, mixed>  $bundle
     * @return list<array<string, mixed>>
     */
    public static function entries(array $bundle): array
    {
        $entries = $bundle['entry'] ?? [];

        return is_array($entries) ? array_values(array_filter($entries, 'is_array')) : [];
    }

    /**
     * Resources in the Bundle, optionally limited to one resourceType.
     *
     * @param  array<string, mixed>  $bundle
     * @return list<array<string, mixed>>
     */
    public static function resources(array $bundle, ?string $resourceType = null): array
    {
        $resources = [];

        foreach (self::entries($bundle) as $entry) {
            $resource = $entry['resource'] ?? null;
            if (! is_array($resource)) {
                continue;
            }

            if ($resourceType !== null && ($resource['resourceType'] ?? null) !== $resourceType) {
                continue;
            }

            $resources[] = $resource;
        }

        return $resources;
    }

    /**
     * Resources that matched the search, skipping `_include`/`_revinclude` and OperationOutcome entries.
     * Entries without `search.mode` are treated as matches.
     *
     * @param  array<string, mixed>  $bundle
     * @return list<array<string, mixed>>
     */
    public static function matches(array $bundle): array
    {
        $resources = [];

        foreach (self::entries($bundle) as $entry) {
            $resource = $entry['resource'] ?? null;
            if (! is_array($resource)) {
                continue;
            }

            $mode = $entry['search']['mode'] ?? 'match';
            if ($mode !== 'match') {
                continue;
            }

            $resources[] = $resource;
        }

        return $resources;
    }

    /**
     * Resources included through `_include` / `_revinclude`.
     *
     * @param  array<string, mixed>  $bundle
     * @return list<array<string, mixed>>
     */
    public static function included(array $bundle): array
    {
        $resources = [];

        foreach (self::entries($bundle) as $entry) {
            if (($entry['search']['mode'] ?? null) === 'include' && is_array($entry['resource'] ?? null)) {
                $resources[] = $entry['resource'];
            }
        }

        return $resources;
    }

    /**
     * URL of a Bundle.link by relation ("next", "previous", "self"...).
     *
     * @param  array<string, mixed>  $bundle
     */
    public static function link(array $bundle, string $relation): ?string
    {
        foreach ($bundle['link'] ?? [] as $link) {
            if (! is_array($link) || ($link['relation'] ?? null) !== $relation) {
                continue;
            }

            $url = $link['url'] ?? null;

            return is_string($url) && $url !== '' ? $url : null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $bundle
     */
    public static function nextUrl(array $bundle): ?string
    {
        return self::link($bundle, 'next');
    }

    /**
     * @param  array<string, mixed>  $bundle
     */
    public static function total(array $bundle): ?int
    {
        $total = $bundle['total'] ?? null;

        return is_int($total) ? $total : null;
    }
}
