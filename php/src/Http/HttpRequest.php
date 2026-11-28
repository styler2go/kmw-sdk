<?php

declare(strict_types=1);

namespace Kmw\Sdk\Http;

/**
 * A request for a Transport. The headers may contain credentials
 * (`X-API-Key` or `Authorization`): never log them.
 */
final readonly class HttpRequest
{
    /**
     * @param string $method HTTP method (always `GET` for this API)
     * @param string $url Absolute URL including the query string; never contains credentials
     * @param array<string, string> $headers Request headers
     * @param float $timeout Timeout for the whole request in seconds; 0 means no timeout
     */
    public function __construct(
        public string $method,
        public string $url,
        public array $headers,
        public float $timeout,
    ) {
    }

    /** @return array{method: string, url: string, headers: array<string, string>, timeout: float} */
    public function __debugInfo(): array
    {
        $headers = [];
        foreach ($this->headers as $name => $value) {
            $sensitive = \in_array(strtolower($name), ['x-api-key', 'authorization'], true);
            $headers[$name] = $sensitive ? '***' : $value;
        }

        return ['method' => $this->method, 'url' => $this->url, 'headers' => $headers, 'timeout' => $this->timeout];
    }
}
