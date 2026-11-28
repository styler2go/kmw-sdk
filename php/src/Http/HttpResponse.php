<?php

declare(strict_types=1);

namespace Kmw\Sdk\Http;

/**
 * A response returned by a Transport.
 */
final readonly class HttpResponse
{
    /** @var array<string, string> */
    public array $headers;

    /**
     * @param int $status HTTP status code
     * @param array<string, string|list<string>> $headers Response headers; names are matched
     *                                                     case-insensitively, repeated headers may be lists
     * @param string $body Response body
     */
    public function __construct(
        public int $status,
        array $headers,
        public string $body,
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $key = strtolower((string) $name);
            $text = \is_array($value) ? implode(', ', $value) : $value;
            $normalized[$key] = isset($normalized[$key]) ? $normalized[$key] . ', ' . $text : $text;
        }
        $this->headers = $normalized;
    }

    /** Value of a header (case-insensitive), or null if absent. */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
