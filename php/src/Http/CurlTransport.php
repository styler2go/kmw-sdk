<?php

declare(strict_types=1);

namespace Kmw\Sdk\Http;

use Kmw\Sdk\Exception\ConnectionException;
use Kmw\Sdk\Exception\TimeoutException;

/**
 * The default transport, based on ext-curl.
 *
 * - The timeout covers the whole request (`CURLOPT_TIMEOUT_MS`); 0 disables it.
 * - Redirects are **not** followed, so the API key is never sent to another host.
 * - Only `http` and `https` URLs are allowed.
 * - Compressed responses are accepted and decoded.
 *
 * Extra curl options (proxy, CA bundle, ...) can be passed to the
 * constructor. They cannot change the URL, method, headers, timeout or how
 * the response is read.
 *
 * ```php
 * $client = new Kachelmann(transport: new CurlTransport([CURLOPT_PROXY => 'http://proxy:3128']));
 * ```
 */
final class CurlTransport implements Transport
{
    /**
     * @param array<int, mixed> $curlOptions Extra `CURLOPT_*` options
     */
    public function __construct(private readonly array $curlOptions = [])
    {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $handle = curl_init();
        if ($handle === false) {
            throw new ConnectionException(\sprintf('%s %s failed: could not initialize curl', $request->method, $request->url));
        }

        /** @var array<string, list<string>> $headers */
        $headers = [];
        $headerLines = [];
        foreach ($request->headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $defaults = [
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_PROTOCOLS => \CURLPROTO_HTTP | \CURLPROTO_HTTPS,
            \CURLOPT_ENCODING => '',
            \CURLOPT_NOSIGNAL => true,
        ];
        $required = [
            \CURLOPT_URL => $request->url,
            \CURLOPT_CUSTOMREQUEST => $request->method,
            \CURLOPT_HTTPHEADER => $headerLines,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_HEADER => false,
            \CURLOPT_TIMEOUT_MS => $request->timeout > 0 ? max(1, (int) ceil($request->timeout * 1000)) : 0,
            \CURLOPT_HEADERFUNCTION => static function (mixed $curl, string $line) use (&$headers): int {
                $trimmed = trim($line);
                if (str_starts_with($trimmed, 'HTTP/')) {
                    // A new response (after 100 Continue or a redirect): start over.
                    $headers = [];
                } elseif (str_contains($trimmed, ':')) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $headers[strtolower(trim($name))][] = trim($value);
                }

                return \strlen($line);
            },
        ];
        if (!curl_setopt_array($handle, array_replace($defaults, $this->curlOptions, $required))) {
            throw new ConnectionException(\sprintf('%s %s failed: invalid curl option', $request->method, $request->url));
        }

        $body = curl_exec($handle);
        if (!\is_string($body)) {
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            if ($errno === \CURLE_OPERATION_TIMEDOUT) {
                throw new TimeoutException($request->timeout, $request->url);
            }

            throw new ConnectionException(\sprintf('%s %s failed: %s (curl error %d)', $request->method, $request->url, $error, $errno));
        }

        return new HttpResponse(curl_getinfo($handle, \CURLINFO_RESPONSE_CODE), $headers, $body);
    }
}
