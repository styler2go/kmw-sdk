<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Support;

use Kmw\Sdk\Http\HttpRequest;
use Kmw\Sdk\Http\HttpResponse;
use Kmw\Sdk\Http\Transport;

/**
 * A transport that answers from a queue and records every request.
 */
final class FakeTransport implements Transport
{
    /** @var list<HttpRequest> */
    public array $requests = [];

    /** @var list<HttpResponse|\Exception> */
    private array $queue;

    public function __construct(HttpResponse|\Exception ...$responses)
    {
        $this->queue = array_values($responses);
    }

    /**
     * A JSON response.
     *
     * @param array<string, string> $headers
     */
    public static function json(mixed $body, int $status = 200, array $headers = []): HttpResponse
    {
        return new HttpResponse($status, $headers + ['content-type' => 'application/json'], json_encode($body, \JSON_THROW_ON_ERROR));
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException('Unexpected request: ' . $request->url);
        }
        if ($next instanceof \Exception) {
            throw $next;
        }

        return $next;
    }

    public function lastRequest(): HttpRequest
    {
        $last = end($this->requests);
        if ($last === false) {
            throw new \LogicException('No request was sent');
        }

        return $last;
    }
}
