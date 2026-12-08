<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use PrashantDhungana\Fhir\Laravel\FhirManager;

/**
 * @method static \PrashantDhungana\Fhir\Client\FhirClient connection(?string $name = null)
 * @method static string getDefaultConnection()
 * @method static \PrashantDhungana\Fhir\Laravel\FhirManager useHttpClient(?\Psr\Http\Client\ClientInterface $http)
 * @method static void purge(?string $name = null)
 * @method static string baseUrl()
 * @method static array<string, mixed> read(string $resourceType, string $id)
 * @method static array<string, mixed> search(string $resourceType, array<string, mixed> $params = [], ?bool $viaPost = null)
 * @method static array<string, mixed>|null nextPage(array<string, mixed> $bundle)
 * @method static \Generator<int, array<string, mixed>> pages(string $resourceType, array<string, mixed> $params = [], ?int $maxPages = null, ?bool $viaPost = null)
 * @method static \Generator<int, array<string, mixed>> searchAll(string $resourceType, array<string, mixed> $params = [], ?int $maxPages = null, ?bool $viaPost = null)
 * @method static array<string, mixed> create(array<string, mixed> $resource, ?string $ifNoneExist = null)
 * @method static array<string, mixed> update(array<string, mixed> $resource, ?string $id = null, ?string $ifMatch = null)
 * @method static array<string, mixed> updateIfUnchanged(array<string, mixed> $resource, ?string $id = null)
 * @method static array<string, mixed> modify(string $resourceType, string $id, callable $change, int $maxAttempts = 3)
 * @method static void delete(string $resourceType, string $id, ?string $ifMatch = null)
 * @method static \PrashantDhungana\Fhir\Client\BundleResponse submit(\PrashantDhungana\Fhir\Builder\BundleBuilder|array<string, mixed> $bundle)
 * @method static array<string, mixed> operation(string $path, array<string, mixed> $query = [], string $method = 'GET', ?array<string, mixed> $body = null)
 * @method static \PrashantDhungana\Fhir\Client\BinaryContent binaryAccessRead(string $resourceType, string $id, string $path)
 * @method static array<string, mixed> binaryAccessWrite(string $resourceType, string $id, string $path, string $content, string $contentType)
 * @method static array<string, mixed> send(string $method, string $pathOrUrl, array<string, mixed> $query = [], ?array<string, mixed> $json = null)
 * @method static \Psr\Http\Message\ResponseInterface request(string $method, string $pathOrUrl, array<string, mixed> $query = [], ?array<string, mixed> $json = null, array<string, string> $headers = [], ?string $rawBody = null)
 *
 * @see FhirManager
 * @see \PrashantDhungana\Fhir\Client\FhirClient
 */
final class Fhir extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FhirManager::class;
    }
}
