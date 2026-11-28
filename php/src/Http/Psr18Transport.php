<?php

declare(strict_types=1);

namespace Kmw\Sdk\Http;

use Kmw\Sdk\Exception\ConnectionException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

/**
 * Sends requests through any PSR-18 HTTP client (Guzzle, Symfony HttpClient,
 * ...). Needs `psr/http-client`, `psr/http-factory` and `psr/http-message`,
 * which this package only suggests.
 *
 * PSR-18 has no per-request timeout: configure the timeout on your client.
 * The client's `timeout` option is not applied, and timeouts surface as
 * ConnectionException. Configure your client not to follow redirects, so
 * that the API key is never sent to another host.
 *
 * ```php
 * $psr17 = new \Nyholm\Psr7\Factory\Psr17Factory();
 * $http = new \Symfony\Component\HttpClient\Psr18Client(
 *     \Symfony\Component\HttpClient\HttpClient::create(['timeout' => 10, 'max_redirects' => 0]),
 * );
 * $client = new Kachelmann(transport: new Psr18Transport($http, $psr17));
 * ```
 */
final class Psr18Transport implements Transport
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
    ) {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $psrRequest = $this->requestFactory->createRequest($request->method, $request->url);
        foreach ($request->headers as $name => $value) {
            $psrRequest = $psrRequest->withHeader($name, $value);
        }

        try {
            $response = $this->client->sendRequest($psrRequest);
        } catch (ClientExceptionInterface $e) {
            throw new ConnectionException(
                \sprintf('%s %s failed: %s', $request->method, $request->url, $e->getMessage()),
                0,
                $e,
            );
        }

        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[(string) $name] = array_values(array_map(strval(...), $values));
        }

        return new HttpResponse($response->getStatusCode(), $headers, (string) $response->getBody());
    }
}
