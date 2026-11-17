<?php

declare(strict_types=1);

namespace Prashant\Fhir\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Prashant\Fhir\Laravel\FhirManager;

/**
 * @method static \Prashant\Fhir\Client\FhirClient connection(?string $name = null)
 * @method static \Prashant\Fhir\Laravel\FhirManager useHttpClient(?\Psr\Http\Client\ClientInterface $http)
 * @method static array<string, mixed> read(string $resourceType, string $id)
 * @method static array<string, mixed> search(string $resourceType, array<string, mixed> $params = [], ?bool $viaPost = null)
 * @method static \Generator<int, array<string, mixed>> searchAll(string $resourceType, array<string, mixed> $params = [], ?int $maxPages = null, ?bool $viaPost = null)
 * @method static array<string, mixed> create(array<string, mixed> $resource, ?string $ifNoneExist = null)
 * @method static array<string, mixed> update(array<string, mixed> $resource, ?string $id = null, ?string $ifMatch = null)
 * @method static array<string, mixed> updateIfUnchanged(array<string, mixed> $resource, ?string $id = null)
 * @method static array<string, mixed> modify(string $resourceType, string $id, callable $change, int $maxAttempts = 3)
 * @method static void delete(string $resourceType, string $id, ?string $ifMatch = null)
 * @method static \Prashant\Fhir\Client\BundleResponse submit(\Prashant\Fhir\Builder\BundleBuilder|array<string, mixed> $bundle)
 * @method static array<string, mixed> operation(string $path, array<string, mixed> $query = [], string $method = 'GET', ?array<string, mixed> $body = null)
 *
 * @see FhirManager
 * @see \Prashant\Fhir\Client\FhirClient
 */
final class Fhir extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FhirManager::class;
    }
}
