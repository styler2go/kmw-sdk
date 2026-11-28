<?php

declare(strict_types=1);

namespace Kmw\Sdk\Internal;

use Kmw\Sdk\Exception\ConnectionException;
use Kmw\Sdk\Exception\RateLimitException;
use Kmw\Sdk\Exception\ServerException;
use Kmw\Sdk\Exception\TimeoutException;

/**
 * Retry decisions, identical to the TypeScript SDK.
 *
 * @internal
 */
final class Retry
{
    private const RETRYABLE_STATUS = [500, 502, 503, 504];

    private function __construct()
    {
    }

    /**
     * Delay in seconds before the next attempt, or null if the error must not
     * be retried.
     *
     * - backoff = min(maxDelay, minDelay · 2^attempt) · (0.5 + random · 0.5)
     * - 429 without retry-after: backoff; with retry-after: the time until
     *   then (at least 0), or no retry if that is more than maxDelay away
     * - 500, 502, 503, 504, connection errors and timeouts: backoff
     * - everything else: no retry
     *
     * @param int $attempt 0 for the first retry
     * @param float $minDelay seconds
     * @param float $maxDelay seconds
     * @param (\Closure(): float)|null $random returns a number in [0, 1); default: mt_rand()
     */
    public static function delay(
        \Throwable $error,
        int $attempt,
        float $minDelay,
        float $maxDelay,
        ?\Closure $random = null,
        ?\DateTimeImmutable $now = null,
    ): ?float {
        $random ??= static fn(): float => mt_rand() / (mt_getrandmax() + 1);
        $backoff = min($maxDelay, $minDelay * 2 ** $attempt) * (0.5 + $random() * 0.5);

        if ($error instanceof RateLimitException) {
            $retryAfter = $error->getRetryAfter();
            if ($retryAfter === null) {
                return $backoff;
            }
            $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $wait = (float) $retryAfter->format('U.u') - (float) $now->format('U.u');

            return $wait <= $maxDelay ? max(0.0, $wait) : null;
        }
        if ($error instanceof ServerException) {
            return \in_array($error->getStatus(), self::RETRYABLE_STATUS, true) ? $backoff : null;
        }
        if ($error instanceof ConnectionException || $error instanceof TimeoutException) {
            return $backoff;
        }

        return null;
    }
}
