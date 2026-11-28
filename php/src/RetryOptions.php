<?php

declare(strict_types=1);

namespace Kmw\Sdk;

use Kmw\Sdk\Exception\InvalidArgumentException;

/**
 * Retry behaviour for transient failures: connection errors, timeouts, HTTP
 * 429 and HTTP 500/502/503/504. Retries are **disabled by default** because
 * plans have a daily request limit.
 *
 * The delay before retry n (starting at 0) is
 * `min(maxDelay, minDelay * 2^n) * random(0.5 … 1.0)`. A 429 response with an
 * `x-ratelimit-retry-after` header waits until that time instead, and is not
 * retried at all if that time lies more than `maxDelay` in the future.
 */
final readonly class RetryOptions
{
    /** @var \Closure(float): void */
    public \Closure $sleep;

    /**
     * @param int $retries Number of retries after the first attempt
     * @param float $minDelay Base delay for the exponential backoff, in seconds
     * @param float $maxDelay Upper bound for a single delay, in seconds
     * @param (\Closure(float): void)|null $sleep Waits the given number of seconds.
     *                                           Default: `usleep()`. Inject your own for tests or event loops.
     *
     * @throws InvalidArgumentException if a number is negative or not finite
     */
    public function __construct(
        public int $retries = 0,
        public float $minDelay = 0.5,
        public float $maxDelay = 10.0,
        ?\Closure $sleep = null,
    ) {
        if ($retries < 0) {
            throw new InvalidArgumentException('retry.retries must be a non-negative number');
        }
        self::nonNegative($minDelay, 'retry.minDelay');
        self::nonNegative($maxDelay, 'retry.maxDelay');
        $this->sleep = $sleep ?? static function (float $seconds): void {
            if ($seconds > 0) {
                usleep((int) round($seconds * 1_000_000));
            }
        };
    }

    private static function nonNegative(float $value, string $name): void
    {
        if (!is_finite($value) || $value < 0) {
            throw new InvalidArgumentException($name . ' must be a non-negative number');
        }
    }
}
