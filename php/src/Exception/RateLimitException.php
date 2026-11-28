<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

/**
 * HTTP 429: the per-minute or per-day request limit was exceeded.
 */
final class RateLimitException extends ApiException
{
    /** When requests are allowed again (from `x-ratelimit-retry-after`), if known. */
    public function getRetryAfter(): ?\DateTimeImmutable
    {
        return $this->getRateLimit()?->retryAfter;
    }
}
