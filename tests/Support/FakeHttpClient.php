<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests\Support;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * PSR-18 client that replays queued responses and records every request.
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<ResponseInterface|ClientExceptionInterface> */
    private array $queue = [];

    /** @var list<RequestInterface> */
    public array $requests = [];

    /**
     * @param  array<string, mixed>|null  $json
     * @param  array<string, string>  $headers
     */
    public function queueJson(?array $json, int $status = 200, array $headers = []): self
    {
        $body = $json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return $this->queue(new Response($status, $headers + ['Content-Type' => 'application/fhir+json'], $body));
    }

    public function queue(ResponseInterface|ClientExceptionInterface $response): self
    {
        $this->queue[] = $response;

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException('No queued response for '.$request->getMethod().' '.$request->getUri());
        }

        if ($next instanceof ClientExceptionInterface) {
            throw $next;
        }

        return $next;
    }

    public function lastRequest(): RequestInterface
    {
        $last = end($this->requests);
        if ($last === false) {
            throw new \LogicException('No requests were sent.');
        }

        return $last;
    }
}
