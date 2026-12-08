<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Laravel;

use Orchestra\Testbench\TestCase;
use PrashantDhungana\Fhir\Client\FhirClient;
use PrashantDhungana\Fhir\Laravel\Facades\Fhir;
use PrashantDhungana\Fhir\Laravel\FhirManager;
use PrashantDhungana\Fhir\Laravel\FhirServiceProvider;
use PrashantDhungana\Fhir\Tests\Support\FakeHttpClient;

final class FhirServiceProviderTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [FhirServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Fhir' => Fhir::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('fhir.connections.default', [
            'base_url' => 'https://fhir.example.org/r4',
            'auth' => [
                'driver' => 'client_credentials',
                'token_url' => 'https://auth.example.org/token',
                'client_id' => 'app',
                'client_secret' => 'secret',
            ],
        ]);
        $app['config']->set('fhir.connections.open', [
            'base_url' => 'https://open.example.org/fhir',
            'auth' => ['driver' => 'none'],
            'search_via_post' => true,
        ]);
    }

    public function test_config_is_merged_and_publishable(): void
    {
        $this->assertSame('default', config('fhir.default'));
        $published = array_map('realpath', array_keys(FhirServiceProvider::pathsToPublish(FhirServiceProvider::class, 'fhir-config')));

        $this->assertSame([realpath(__DIR__.'/../../config/fhir.php')], $published);
    }

    public function test_injects_default_connection_and_resolves_named_ones(): void
    {
        $manager = $this->app->make(FhirManager::class);

        $this->assertSame('https://fhir.example.org/r4', $this->app->make(FhirClient::class)->baseUrl());
        $this->assertSame('https://open.example.org/fhir', $manager->connection('open')->baseUrl());
        $this->assertSame($manager->connection('open'), $manager->connection('open'));
        $this->assertSame($manager, $this->app->make('fhir'));
    }

    public function test_facade_fetches_token_caches_it_and_calls_server(): void
    {
        $http = (new FakeHttpClient())
            ->queueJson(['access_token' => 'tok-1', 'expires_in' => 3600])
            ->queueJson(['resourceType' => 'Patient', 'id' => '1'])
            ->queueJson(['resourceType' => 'Patient', 'id' => '2']);

        Fhir::useHttpClient($http);

        $this->assertSame('1', Fhir::read('Patient', '1')['id']);
        Fhir::purge();
        $this->assertSame('2', Fhir::read('Patient', '2')['id']);

        // The second client found the token in Laravel's cache instead of asking again.
        $this->assertCount(3, $http->requests);
        $this->assertSame('https://auth.example.org/token', (string) $http->requests[0]->getUri());
        $this->assertSame('Bearer tok-1', $http->requests[2]->getHeaderLine('Authorization'));
    }

    public function test_connection_without_auth_and_with_post_search(): void
    {
        $http = (new FakeHttpClient())->queueJson(['resourceType' => 'Bundle']);
        Fhir::useHttpClient($http);

        Fhir::connection('open')->search('Patient', ['name' => 'Jane']);

        $request = $http->lastRequest();
        $this->assertFalse($request->hasHeader('Authorization'));
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://open.example.org/fhir/Patient/_search', (string) $request->getUri());
    }

    public function test_missing_connection_and_bad_auth_give_clear_errors(): void
    {
        $manager = $this->app->make(FhirManager::class);

        try {
            $manager->connection('nope');
            $this->fail('Expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('FHIR connection [nope] is not configured', $e->getMessage());
        }

        config()->set('fhir.connections.broken', ['base_url' => 'https://x.example', 'auth' => ['driver' => 'client_credentials', 'token_url' => 'https://x.example/token']]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('missing auth.client_id');

        $manager->connection('broken');
    }
}
