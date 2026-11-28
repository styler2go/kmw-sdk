<?php

declare(strict_types=1);

namespace Kmw\Sdk;

/**
 * Rate-limit state as reported by the API in its `x-ratelimit-*` response
 * headers. The Hobby plan allows 120 requests per minute and 700 per day;
 * Business Starter allows 250 requests per minute.
 */
final readonly class RateLimit
{
    /**
     * @param int|null $limit Value of `x-ratelimit-limit`: the request quota of the current window
     * @param int|null $remaining Value of `x-ratelimit-remaining`: requests left in the current window
     * @param \DateTimeImmutable|null $retryAfter Value of `x-ratelimit-retry-after`: when requests are allowed again
     */
    public function __construct(
        public ?int $limit = null,
        public ?int $remaining = null,
        public ?\DateTimeImmutable $retryAfter = null,
    ) {
    }

    /**
     * Reads the `x-ratelimit-*` headers. Returns null if none of them is
     * present. `x-ratelimit-retry-after` may be an ISO 8601 timestamp (what
     * the API sends), an HTTP date or a number of seconds.
     *
     * @param array<string, string> $headers Response headers with lower-case names
     */
    public static function fromHeaders(array $headers, ?\DateTimeImmutable $now = null): ?self
    {
        $limit = self::toInt($headers['x-ratelimit-limit'] ?? null);
        $remaining = self::toInt($headers['x-ratelimit-remaining'] ?? null);
        $retryAfter = self::parseRetryAfter($headers['x-ratelimit-retry-after'] ?? null, $now);
        if ($limit === null && $remaining === null && $retryAfter === null) {
            return null;
        }

        return new self($limit, $remaining, $retryAfter);
    }

    /**
     * Parses an `x-ratelimit-retry-after` value: a number of seconds from
     * `$now`, an ISO 8601 timestamp (without offset: UTC) or an HTTP date.
     * Returns null for anything else.
     */
    public static function parseRetryAfter(?string $value, ?\DateTimeImmutable $now = null): ?\DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $utc = new \DateTimeZone('UTC');

        if (is_numeric($value)) {
            $seconds = (float) $value;
            if (!is_finite($seconds)) {
                return null;
            }
            $base = $now ?? new \DateTimeImmutable('now', $utc);
            $micros = (int) round($seconds * 1_000_000);

            return $base->modify(\sprintf('%+d microseconds', $micros));
        }

        $iso = '/^\d{4}-\d{2}-\d{2}(?:[Tt ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,9})?)?(?:[Zz]|[+-]\d{2}(?::?\d{2})?)?)?$/D';
        if (preg_match($iso, $value) === 1) {
            try {
                return new \DateTimeImmutable($value, $utc);
            } catch (\Exception) {
                return null;
            }
        }

        $httpDate = \DateTimeImmutable::createFromFormat('!D, d M Y H:i:s \G\M\T', $value, $utc);

        return $httpDate === false ? null : $httpDate;
    }

    private static function toInt(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if (preg_match('/^[+-]?\d+$/D', $value) !== 1) {
            return null;
        }

        return (int) $value;
    }
}
