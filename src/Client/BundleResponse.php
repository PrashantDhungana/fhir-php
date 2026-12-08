<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Client;

use PrashantDhungana\Fhir\DataType\Reference;

/**
 * The server's answer to a transaction or batch, matched back to what you sent.
 *
 * Response entries come back in the same order as request entries, so each result can be
 * looked up by its position (0, 1, 2...) or by the placeholder that BundleBuilder::create()
 * returned ("urn:uuid:...").
 */
final class BundleResponse
{
    /**
     * @param  array<string, mixed>  $request  The Bundle that was sent
     * @param  array<string, mixed>  $response  The Bundle the server returned
     */
    public function __construct(
        private readonly array $request,
        private readonly array $response,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function raw(): array
    {
        return $this->response;
    }

    public function count(): int
    {
        return count($this->responseEntries());
    }

    /**
     * HTTP status of one entry, e.g. 201.
     */
    public function status(int|string $entry): ?int
    {
        $status = $this->entry($entry)['response']['status'] ?? null;

        return is_string($status) && preg_match('/^\s*(\d{3})/', $status, $m) === 1 ? (int) $m[1] : null;
    }

    public function succeeded(int|string $entry): bool
    {
        $status = $this->status($entry);

        return $status !== null && $status >= 200 && $status < 300;
    }

    /**
     * The Location of one entry, e.g. "Patient/123/_history/1".
     */
    public function location(int|string $entry): ?string
    {
        $location = $this->entry($entry)['response']['location'] ?? null;

        return is_string($location) && $location !== '' ? $location : null;
    }

    /**
     * Server-assigned id of one entry, from its Location or returned resource.
     */
    public function id(int|string $entry): ?string
    {
        $fromLocation = Reference::id($this->location($entry));
        if ($fromLocation !== null) {
            return $fromLocation;
        }

        $id = $this->resource($entry)['id'] ?? null;

        return is_scalar($id) && (string) $id !== '' ? (string) $id : null;
    }

    /**
     * The resource the server returned for one entry (when it sent one).
     *
     * @return array<string, mixed>|null
     */
    public function resource(int|string $entry): ?array
    {
        $resource = $this->entry($entry)['resource'] ?? null;

        return is_array($resource) ? $resource : null;
    }

    /**
     * OperationOutcome for one entry (batches report per-entry errors here).
     *
     * @return array<string, mixed>|null
     */
    public function outcome(int|string $entry): ?array
    {
        $outcome = $this->entry($entry)['response']['outcome'] ?? null;

        return is_array($outcome) ? $outcome : null;
    }

    /**
     * Placeholder => server id for every create in the Bundle.
     *
     * @return array<string, string|null>
     */
    public function ids(): array
    {
        $ids = [];

        foreach ($this->requestEntries() as $index => $entry) {
            $fullUrl = $entry['fullUrl'] ?? null;
            if (is_string($fullUrl) && str_starts_with($fullUrl, 'urn:')) {
                $ids[$fullUrl] = $this->id($index);
            }
        }

        return $ids;
    }

    /**
     * Positions of entries that did not succeed (useful for batches).
     *
     * @return list<int>
     */
    public function failures(): array
    {
        $failed = [];

        foreach (array_keys($this->responseEntries()) as $index) {
            if (! $this->succeeded($index)) {
                $failed[] = $index;
            }
        }

        return $failed;
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(int|string $entry): array
    {
        $index = is_int($entry) ? $entry : $this->indexOf($entry);
        $entries = $this->responseEntries();

        if (! array_key_exists($index, $entries)) {
            throw new \OutOfBoundsException("The response has no entry at position {$index}.");
        }

        return $entries[$index];
    }

    private function indexOf(string $fullUrl): int
    {
        foreach ($this->requestEntries() as $index => $entry) {
            if (($entry['fullUrl'] ?? null) === $fullUrl) {
                return $index;
            }
        }

        throw new \OutOfBoundsException("No entry with fullUrl {$fullUrl} was sent.");
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function requestEntries(): array
    {
        $entries = $this->request['entry'] ?? [];

        return is_array($entries) ? array_values(array_filter($entries, 'is_array')) : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function responseEntries(): array
    {
        $entries = $this->response['entry'] ?? [];

        return is_array($entries) ? array_values(array_filter($entries, 'is_array')) : [];
    }
}
