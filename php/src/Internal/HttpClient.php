<?php

declare(strict_types=1);

namespace Kmw\Sdk\Internal;

use Kmw\Sdk\Exception\ApiException;
use Kmw\Sdk\Exception\ConnectionException;
use Kmw\Sdk\Exception\InvalidResponseException;
use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Exception\MissingApiKeyException;
use Kmw\Sdk\Http\HttpRequest;
use Kmw\Sdk\Http\HttpResponse;
use Kmw\Sdk\Http\Transport;
use Kmw\Sdk\RateLimit;
use Kmw\Sdk\RetryOptions;

/**
 * Authentication, timeouts, retries and error mapping around a Transport.
 *
 * Auth modes:
 * - `required`: send the credentials; throw MissingApiKeyException before
 *   any network traffic if none are configured
 * - `optional`: send the credentials if some are configured
 * - `none`: never send credentials (public endpoints)
 *
 * @internal
 */
final class HttpClient
{
    private const MAX_ERROR_BODY = 2000;

    private ?RateLimit $rateLimit = null;

    /**
     * @param array<string, string> $headers Extra headers; credential headers are dropped
     * @param float $timeout Default per-attempt timeout in seconds; 0 means none
     */
    public function __construct(
        private readonly Transport $transport,
        private readonly ?Credentials $credentials,
        private readonly string $baseUrl,
        private readonly float $timeout,
        private readonly RetryOptions $retry,
        private readonly array $headers,
    ) {
    }

    /** Rate-limit headers of the most recent response, if the API sent any. */
    public function rateLimit(): ?RateLimit
    {
        return $this->rateLimit;
    }

    /**
     * Absolute URL for a path, without credentials.
     *
     * @param array<string, mixed> $query
     */
    public function url(string $path, array $query = []): string
    {
        return $this->baseUrl . $path . Query::build($query);
    }

    /**
     * GET a JSON resource and decode it (objects as associative arrays).
     *
     * @param array<string, mixed> $query
     * @param 'required'|'optional'|'none' $auth
     *
     * @throws KachelmannException
     */
    public function getJson(
        string $path,
        array $query = [],
        string $auth = 'required',
        string $accept = 'application/json',
        ?float $timeout = null,
    ): mixed {
        $url = $this->url($path, $query);
        $body = $this->send($url, $auth, $accept, $timeout);
        try {
            return json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidResponseException(\sprintf('GET %s returned a body that is not valid JSON', $url), 0, $e);
        }
    }

    /**
     * GET a text resource.
     *
     * @param array<string, mixed> $query
     * @param 'required'|'optional'|'none' $auth
     *
     * @throws KachelmannException
     */
    public function getText(
        string $path,
        array $query = [],
        string $auth = 'required',
        string $accept = 'text/plain',
        ?float $timeout = null,
    ): string {
        return $this->send($this->url($path, $query), $auth, $accept, $timeout);
    }

    /**
     * @param 'required'|'optional'|'none' $auth
     *
     * @throws KachelmannException
     */
    private function send(string $url, string $auth, string $accept, ?float $timeout): string
    {
        $timeout ??= $this->timeout;
        for ($attempt = 0; ; ++$attempt) {
            try {
                return $this->attempt($url, $auth, $accept, $timeout);
            } catch (KachelmannException $error) {
                $delay = $attempt < $this->retry->retries
                    ? Retry::delay($error, $attempt, $this->retry->minDelay, $this->retry->maxDelay)
                    : null;
                if ($delay === null) {
                    throw $error;
                }
                ($this->retry->sleep)($delay);
            }
        }
    }

    /**
     * @param 'required'|'optional'|'none' $auth
     *
     * @throws KachelmannException
     */
    private function attempt(string $url, string $auth, string $accept, float $timeout): string
    {
        $headers = [];
        foreach ($this->headers as $name => $value) {
            // Credentials are only ever set below, never through custom headers.
            if (preg_match('/^(x-api-key|authorization|accept)$/iD', $name) !== 1) {
                $headers[$name] = $value;
            }
        }
        $headers['Accept'] = $accept;
        if ($auth === 'required' && $this->credentials === null) {
            throw new MissingApiKeyException();
        }
        if ($auth !== 'none' && $this->credentials !== null) {
            $headers[$this->credentials->header] = $this->credentials->value;
        }

        $request = new HttpRequest('GET', $url, $headers, $timeout);
        try {
            $response = $this->transport->send($request);
        } catch (KachelmannException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new ConnectionException(\sprintf('GET %s failed: %s', $url, $e->getMessage()), 0, $e);
        }

        $rateLimit = RateLimit::fromHeaders($response->headers);
        if ($rateLimit !== null) {
            $this->rateLimit = $rateLimit;
        }

        if ($response->status < 200 || $response->status > 299) {
            throw ApiException::fromResponse($response->status, 'GET', $url, self::errorBody($response), $rateLimit);
        }

        return $response->body;
    }

    /**
     * Error body: decoded JSON, otherwise the text (truncated), or null if empty.
     */
    private static function errorBody(HttpResponse $response): mixed
    {
        $text = $response->body;
        if ($text === '') {
            return null;
        }
        try {
            return json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            if (\strlen($text) <= self::MAX_ERROR_BODY) {
                return $text;
            }
            $cut = preg_match('/^.{' . self::MAX_ERROR_BODY . '}/su', $text, $match) === 1
                ? $match[0]
                : substr($text, 0, self::MAX_ERROR_BODY);

            return $cut === $text ? $text : $cut . '…';
        }
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->baseUrl,
            'timeout' => $this->timeout,
            'credentials' => $this->credentials === null ? null : $this->credentials->header . ': ***',
            'rateLimit' => $this->rateLimit,
        ];
    }
}
