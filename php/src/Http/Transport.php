<?php

declare(strict_types=1);

namespace Kmw\Sdk\Http;

use Kmw\Sdk\Exception\ConnectionException;
use Kmw\Sdk\Exception\TimeoutException;

/**
 * Sends one HTTP request. The default implementation is CurlTransport;
 * Psr18Transport adapts any PSR-18 client. Implement it yourself for tests,
 * logging or other HTTP stacks.
 *
 * A transport returns every response, whatever its status code, and must not
 * follow redirects or retry: the client does the status mapping and retries.
 */
interface Transport
{
    /**
     * @throws TimeoutException if `$request->timeout` elapsed
     * @throws ConnectionException if no response arrived (DNS, TCP, TLS, ...)
     * @throws \Exception any other exception; the client wraps it in a ConnectionException
     */
    public function send(HttpRequest $request): HttpResponse;
}
