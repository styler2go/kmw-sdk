<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

use Kmw\Sdk\RateLimit;

/**
 * The API answered with a non-2xx status code. More specific subclasses exist
 * for 400, 401, 403, 404, 429 and 5xx; other codes use this class.
 *
 * The message has the form
 * `GET <url> failed with HTTP <status> (<title>: <detail>). <hint>`.
 * The URL never contains credentials: the API key is sent as a header.
 */
class ApiException extends \RuntimeException implements KachelmannException
{
    /** @var array<array-key, mixed>|null */
    private readonly ?array $problem;

    /**
     * @param int $status HTTP status code
     * @param string $method HTTP method, e.g. `GET`
     * @param string $url Request URL (without credentials)
     * @param mixed $body Parsed JSON body, the body text (truncated to 2000 characters) or null if empty
     * @param RateLimit|null $rateLimit Rate-limit headers of the failed response
     * @param string|null $hint Extra explanation appended to the message
     */
    public function __construct(
        private readonly int $status,
        private readonly string $method,
        private readonly string $url,
        private readonly mixed $body = null,
        private readonly ?RateLimit $rateLimit = null,
        ?string $hint = null,
        ?\Throwable $previous = null,
    ) {
        $problem = self::problemOf($body);
        $this->problem = $problem;

        $reason = [];
        foreach (['title', 'detail'] as $key) {
            $value = $problem[$key] ?? null;
            if (\is_scalar($value) && (bool) $value) {
                $reason[] = \is_bool($value) ? 'true' : (string) $value;
            }
        }
        $reasonText = implode(': ', $reason);

        $message = \sprintf('%s %s failed with HTTP %d', $method, $url, $status);
        if ($reasonText !== '') {
            $message .= ' (' . $reasonText . ')';
        }
        if ($hint !== null && $hint !== '') {
            $message .= '. ' . $hint;
        }

        parent::__construct($message, $status, $previous);
    }

    /**
     * Creates the most specific exception for an HTTP status code.
     *
     * @internal
     */
    public static function fromResponse(
        int $status,
        string $method,
        string $url,
        mixed $body,
        ?RateLimit $rateLimit,
    ): self {
        return match (true) {
            $status === 400 => new BadRequestException($status, $method, $url, $body, $rateLimit),
            $status === 401 => new AuthenticationException($status, $method, $url, $body, $rateLimit),
            $status === 403 => new PermissionDeniedException($status, $method, $url, $body, $rateLimit),
            $status === 404 => new NotFoundException($status, $method, $url, $body, $rateLimit),
            $status === 429 => new RateLimitException($status, $method, $url, $body, $rateLimit),
            $status >= 500 => new ServerException($status, $method, $url, $body, $rateLimit),
            default => new self($status, $method, $url, $body, $rateLimit),
        };
    }

    /** HTTP status code. */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** HTTP method of the failed request. */
    public function getMethod(): string
    {
        return $this->method;
    }

    /** Request URL (without credentials). */
    public function getUrl(): string
    {
        return $this->url;
    }

    /**
     * Problem details (`type`, `title`, `status`, `detail`), if the response
     * body contained a JSON object with a `title` or `detail`.
     *
     * @return array<array-key, mixed>|null
     */
    public function getProblem(): ?array
    {
        return $this->problem;
    }

    /**
     * Response body: decoded JSON (objects as associative arrays), the body
     * text (truncated to 2000 characters), or null if the body was empty.
     */
    public function getBody(): mixed
    {
        return $this->body;
    }

    /** Rate-limit headers of the failed response, if the API sent any. */
    public function getRateLimit(): ?RateLimit
    {
        return $this->rateLimit;
    }

    /** @return array<array-key, mixed>|null */
    private static function problemOf(mixed $body): ?array
    {
        if (\is_array($body) && (\array_key_exists('title', $body) || \array_key_exists('detail', $body))) {
            return $body;
        }

        return null;
    }
}
