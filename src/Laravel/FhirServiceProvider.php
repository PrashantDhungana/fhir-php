<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Laravel;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use PrashantDhungana\Fhir\Client\FhirClient;

final class FhirServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/fhir.php', 'fhir');

        $this->app->singleton(FhirManager::class, static fn (Application $app) => new FhirManager(
            $app->make('config'),
            $app->make('cache'),
        ));
        $this->app->alias(FhirManager::class, 'fhir');

        // Inject FhirClient to get the default connection.
        $this->app->bind(FhirClient::class, static fn (Application $app) => $app->make(FhirManager::class)->connection());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../../config/fhir.php' => $this->app->configPath('fhir.php'),
            ], 'fhir-config');
        }
    }
}
