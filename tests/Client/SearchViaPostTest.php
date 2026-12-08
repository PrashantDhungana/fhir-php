<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Client;

use PHPUnit\Framework\TestCase;
use PrashantDhungana\Fhir\Auth\StaticTokenProvider;
use PrashantDhungana\Fhir\Client\FhirClient;
use PrashantDhungana\Fhir\Tests\Support\FakeHttpClient;
use PrashantDhungana\Fhir\Tests\Support\MakesClient;

final class SearchViaPostTest extends TestCase
{
    use MakesClient;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
    }

    public function test_search_via_post_keeps_values_out_of_the_url(): void
    {
        $this->http->queueJson(['resourceType' => 'Bundle']);

        $this->makeClient()->search('Patient', ['email' => 'jane@example.com', 'identifier' => 'http://example.org/mrn|123'], viaPost: true);

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(self::BASE.'/Patient/_search', (string) $request->getUri());
        $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        $this->assertStringNotContainsString('jane', (string) $request->getUri());
        $this->assertSame('email=jane%40example.com&identifier=http://example.org/mrn|123', (string) $request->getBody());
    }

    public function test_client_default_applies_to_search_all_and_follows_next_links_with_get(): void
    {
        $this->http
            ->queueJson([
                'resourceType' => 'Bundle',
                'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => '1']]],
                'link' => [['relation' => 'next', 'url' => self::BASE.'?_getpages=abc']],
            ])
            ->queueJson(['resourceType' => 'Bundle', 'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => '2']]]]);

        $ids = array_column(iterator_to_array($this->makeClient(searchViaPost: true)->searchAll('Patient', ['name' => 'Jane']), false), 'id');

        $this->assertSame(['1', '2'], $ids);
        $this->assertSame('POST', $this->http->requests[0]->getMethod());
        $this->assertSame('GET', $this->http->requests[1]->getMethod());
    }

    public function test_per_call_flag_overrides_client_default(): void
    {
        $this->http->queueJson(['resourceType' => 'Bundle']);

        $this->makeClient(searchViaPost: true)->search('Patient', ['_id' => '1'], viaPost: false);

        $this->assertSame('GET', $this->http->lastRequest()->getMethod());
    }

    public function test_post_search_is_retried_like_a_read(): void
    {
        $this->http->queueJson(null, 503)->queueJson(['resourceType' => 'Bundle']);

        $this->makeClient()->search('Patient', [], viaPost: true);

        $this->assertCount(2, $this->http->requests);
    }

    public function test_make_discovers_guzzle(): void
    {
        $client = FhirClient::make(self::BASE, new StaticTokenProvider('t'), $this->http);
        $this->http->queueJson(['resourceType' => 'CapabilityStatement']);

        $client->send('GET', 'metadata');

        $this->assertSame(self::BASE.'/metadata', (string) $this->http->lastRequest()->getUri());
        $this->assertInstanceOf(FhirClient::class, FhirClient::make(self::BASE));
    }
}
