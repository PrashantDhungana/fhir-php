<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Builder;

use PrashantDhungana\Fhir\Client\ETag;

/**
 * Builds a transaction or batch Bundle.
 *
 *     $tx = BundleBuilder::transaction();
 *
 *     // create() returns a placeholder reference ("urn:uuid:...") that other entries can use;
 *     // the server swaps it for the real id when it processes the transaction.
 *     $patientRef = $tx->create($patient, ifNoneExist: 'identifier=http://example.org/mrn|12345');
 *
 *     $tx->create(AppointmentBuilder::make()->patient($patientRef)->...->toArray());
 *
 *     $response = $fhir->submit($tx);
 *     $patientId = $response->id($patientRef);
 *
 * Transaction: all entries succeed or none do. Batch: each entry succeeds or fails on its own.
 */
final class BundleBuilder
{
    public const TRANSACTION = 'transaction';

    public const BATCH = 'batch';

    /** @var list<array<string, mixed>> */
    private array $entries = [];

    /** @var \Closure(): string */
    private \Closure $uuid;

    /**
     * @param  (\Closure(): string)|null  $uuid  Generates placeholder UUIDs; for tests
     */
    private function __construct(private readonly string $type, ?\Closure $uuid = null)
    {
        $this->uuid = $uuid ?? self::uuidV4(...);
    }

    /**
     * @param  (\Closure(): string)|null  $uuid
     */
    public static function transaction(?\Closure $uuid = null): self
    {
        return new self(self::TRANSACTION, $uuid);
    }

    /**
     * @param  (\Closure(): string)|null  $uuid
     */
    public static function batch(?\Closure $uuid = null): self
    {
        return new self(self::BATCH, $uuid);
    }

    /**
     * POST a new resource. Returns its placeholder reference ("urn:uuid:...") to use in
     * other entries' references, and to look the result up on the BundleResponse.
     *
     * @param  array<string, mixed>  $resource
     * @param  string|null  $ifNoneExist  Conditional create, e.g. "identifier=http://x|123":
     *                                    if exactly one match exists, it is used instead of creating a duplicate
     */
    public function create(array $resource, ?string $ifNoneExist = null): string
    {
        $type = $this->resourceType($resource);
        unset($resource['id']);

        $fullUrl = 'urn:uuid:'.($this->uuid)();
        $request = ['method' => 'POST', 'url' => $type];
        if ($ifNoneExist !== null) {
            $request['ifNoneExist'] = $ifNoneExist;
        }

        $this->entries[] = ['fullUrl' => $fullUrl, 'resource' => $resource, 'request' => $request];

        return $fullUrl;
    }

    /**
     * PUT a resource by id.
     *
     * @param  array<string, mixed>  $resource
     * @param  string|null  $ifMatch  versionId or ETag; the entry fails if the resource changed since
     */
    public function update(array $resource, ?string $id = null, ?string $ifMatch = null): self
    {
        $type = $this->resourceType($resource);
        $id ??= isset($resource['id']) ? (string) $resource['id'] : null;
        if ($id === null || $id === '') {
            throw new \InvalidArgumentException('update() needs an id, either as an argument or in $resource["id"].');
        }

        $resource['id'] = $id;
        $request = ['method' => 'PUT', 'url' => $type.'/'.$id];
        if ($ifMatch !== null) {
            $request['ifMatch'] = ETag::normalise($ifMatch);
        }

        $this->entries[] = ['fullUrl' => $type.'/'.$id, 'resource' => $resource, 'request' => $request];

        return $this;
    }

    /**
     * PUT using the resource's own meta.versionId as If-Match.
     *
     * @param  array<string, mixed>  $resource
     */
    public function updateIfUnchanged(array $resource, ?string $id = null): self
    {
        $versionId = ETag::versionIdOf($resource);
        if ($versionId === null) {
            throw new \InvalidArgumentException('updateIfUnchanged() needs meta.versionId on the resource.');
        }

        return $this->update($resource, $id, $versionId);
    }

    /**
     * Conditional update: PUT [type]?search. Updates the single match, or creates it when there is none.
     *
     * @param  array<string, mixed>  $resource
     */
    public function conditionalUpdate(array $resource, string $search): self
    {
        $type = $this->resourceType($resource);
        unset($resource['id']);

        $this->entries[] = [
            'fullUrl' => 'urn:uuid:'.($this->uuid)(),
            'resource' => $resource,
            'request' => ['method' => 'PUT', 'url' => $type.'?'.ltrim($search, '?')],
        ];

        return $this;
    }

    public function delete(string $resourceType, string $id, ?string $ifMatch = null): self
    {
        $request = ['method' => 'DELETE', 'url' => $resourceType.'/'.$id];
        if ($ifMatch !== null) {
            $request['ifMatch'] = ETag::normalise($ifMatch);
        }

        $this->entries[] = ['request' => $request];

        return $this;
    }

    public function conditionalDelete(string $resourceType, string $search): self
    {
        $this->entries[] = ['request' => ['method' => 'DELETE', 'url' => $resourceType.'?'.ltrim($search, '?')]];

        return $this;
    }

    /**
     * GET inside the Bundle, e.g. read('Patient/123') or read('Appointment?patient=Patient/123').
     * Mostly useful in batches, to fetch several things in one round trip.
     */
    public function read(string $relativeUrl): self
    {
        $this->entries[] = ['request' => ['method' => 'GET', 'url' => ltrim($relativeUrl, '/')]];

        return $this;
    }

    public function count(): int
    {
        return count($this->entries);
    }

    public function type(): string
    {
        return $this->type;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->entries === []) {
            throw new \InvalidArgumentException('A '.$this->type.' Bundle needs at least one entry.');
        }

        return [
            'resourceType' => 'Bundle',
            'type' => $this->type,
            'entry' => $this->entries,
        ];
    }

    /**
     * @param  array<string, mixed>  $resource
     */
    private function resourceType(array $resource): string
    {
        $type = $resource['resourceType'] ?? null;
        if (! is_string($type) || $type === '') {
            throw new \InvalidArgumentException('Resource is missing "resourceType".');
        }

        return $type;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
