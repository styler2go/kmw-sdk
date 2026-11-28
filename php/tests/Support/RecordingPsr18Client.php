<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Support;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A PSR-18 client that returns one response (or throws) and records the request.
 */
final class RecordingPsr18Client implements ClientInterface
{
    public ?RequestInterface $request = null;

    public function __construct(private readonly ResponseInterface|ClientExceptionInterface $result) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->request = $request;
        if ($this->result instanceof ClientExceptionInterface) {
            throw $this->result;
        }

        return $this->result;
    }
}
