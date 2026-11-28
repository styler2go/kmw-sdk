<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Unit;

use Kmw\Sdk\Exception\ApiException;
use Kmw\Sdk\Exception\BadRequestException;
use Kmw\Sdk\Exception\ConnectionException;
use Kmw\Sdk\Exception\InvalidArgumentException;
use Kmw\Sdk\Exception\InvalidResponseException;
use Kmw\Sdk\Exception\RateLimitException;
use Kmw\Sdk\Exception\ServerException;
use Kmw\Sdk\Exception\TimeoutException;
use Kmw\Sdk\Internal\Retry;
use Kmw\Sdk\RateLimit;
use Kmw\Sdk\RetryOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RetryTest extends TestCase
{
    public function testBackoffStaysWithinHalfAndFullExponentialDelay(): void
    {
        $error = new ConnectionException('down');
        foreach ([0, 1, 2, 3, 10] as $attempt) {
            $full = min(10.0, 0.5 * 2 ** $attempt);
            $low = Retry::delay($error, $attempt, 0.5, 10.0, static fn(): float => 0.0);
            $high = Retry::delay($error, $attempt, 0.5, 10.0, static fn(): float => 0.999999);
            self::assertSame($full * 0.5, $low, 'attempt ' . $attempt);
            self::assertNotNull($high);
            self::assertEqualsWithDelta($full, $high, 1e-5, 'attempt ' . $attempt);
            self::assertLessThanOrEqual($full, $high);
        }
    }

    public function testBackoffWithDefaultRandomIsWithinBounds(): void
    {
        for ($i = 0; $i < 200; ++$i) {
            $delay = Retry::delay(new TimeoutException(1.0, 'https://example.invalid/'), 2, 0.5, 10.0);
            self::assertNotNull($delay);
            self::assertGreaterThanOrEqual(1.0, $delay);
            self::assertLessThanOrEqual(2.0, $delay);
        }
    }

    /**
     * @return iterable<string, array{\Throwable, bool}>
     */
    public static function errors(): iterable
    {
        yield 'connection' => [new ConnectionException('x'), true];
        yield 'timeout' => [new TimeoutException(1.0, 'u'), true];
        foreach ([500, 502, 503, 504] as $status) {
            yield 'server ' . $status => [new ServerException($status, 'GET', 'u'), true];
        }
        yield 'server 501' => [new ServerException(501, 'GET', 'u'), false];
        yield 'bad request' => [new BadRequestException(400, 'GET', 'u'), false];
        yield 'other api' => [new ApiException(418, 'GET', 'u'), false];
        yield 'invalid response' => [new InvalidResponseException('x'), false];
        yield 'invalid argument' => [new InvalidArgumentException('x'), false];
        yield 'rate limit without retry-after' => [new RateLimitException(429, 'GET', 'u'), true];
    }

    #[DataProvider('errors')]
    public function testOnlyTransientErrorsAreRetried(\Throwable $error, bool $retried): void
    {
        $delay = Retry::delay($error, 0, 0.5, 10.0, static fn(): float => 0.0);
        self::assertSame($retried, $delay !== null);
    }

    public function testRateLimitWaitsUntilRetryAfter(): void
    {
        $now = new \DateTimeImmutable('2026-01-01T00:00:00Z');
        $error = new RateLimitException(429, 'GET', 'u', null, new RateLimit(retryAfter: $now->modify('+3 seconds')));
        self::assertSame(3.0, Retry::delay($error, 0, 0.5, 10.0, null, $now));
    }

    public function testRateLimitInThePastRetriesImmediately(): void
    {
        $now = new \DateTimeImmutable('2026-01-01T00:00:00Z');
        $error = new RateLimitException(429, 'GET', 'u', null, new RateLimit(retryAfter: $now->modify('-3 seconds')));
        self::assertSame(0.0, Retry::delay($error, 0, 0.5, 10.0, null, $now));
    }

    public function testRateLimitBeyondMaxDelayIsNotRetried(): void
    {
        $now = new \DateTimeImmutable('2026-01-01T00:00:00Z');
        $error = new RateLimitException(429, 'GET', 'u', null, new RateLimit(retryAfter: $now->modify('+1 hour')));
        self::assertNull(Retry::delay($error, 0, 0.5, 10.0, null, $now));
    }

    /**
     * @return iterable<string, array{\Closure(): RetryOptions}>
     */
    public static function invalidRetryOptions(): iterable
    {
        yield 'negative retries' => [static fn(): RetryOptions => new RetryOptions(retries: -1)];
        yield 'negative minDelay' => [static fn(): RetryOptions => new RetryOptions(minDelay: -0.1)];
        yield 'infinite maxDelay' => [static fn(): RetryOptions => new RetryOptions(maxDelay: \INF)];
        yield 'NaN minDelay' => [static fn(): RetryOptions => new RetryOptions(minDelay: \NAN)];
    }

    /**
     * @param \Closure(): RetryOptions $create
     */
    #[DataProvider('invalidRetryOptions')]
    public function testRetryOptionsRejectInvalidValues(\Closure $create): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a non-negative number');

        $create();
    }
}
