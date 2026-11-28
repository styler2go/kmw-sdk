<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Unit;

use Kmw\Sdk\RateLimit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RateLimitTest extends TestCase
{
    public function testParsesHeaders(): void
    {
        $rateLimit = RateLimit::fromHeaders([
            'x-ratelimit-limit' => '1000',
            'x-ratelimit-remaining' => ' 998 ',
            'x-ratelimit-retry-after' => '2026-01-01T12:00:00+00:00',
        ]);
        self::assertNotNull($rateLimit);
        self::assertSame(1000, $rateLimit->limit);
        self::assertSame(998, $rateLimit->remaining);
        self::assertEquals(new \DateTimeImmutable('2026-01-01T12:00:00Z'), $rateLimit->retryAfter);
    }

    public function testNoHeadersMeansNoRateLimit(): void
    {
        self::assertNull(RateLimit::fromHeaders([]));
        self::assertNull(RateLimit::fromHeaders(['x-ratelimit-limit' => 'many']));
    }

    public function testInvalidNumbersBecomeNull(): void
    {
        $rateLimit = RateLimit::fromHeaders(['x-ratelimit-limit' => '1.5', 'x-ratelimit-remaining' => '7']);
        self::assertNotNull($rateLimit);
        self::assertNull($rateLimit->limit);
        self::assertSame(7, $rateLimit->remaining);
        self::assertNull($rateLimit->retryAfter);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function retryAfterValues(): iterable
    {
        yield 'ISO with offset' => ['2026-03-01T10:00:00+01:00', '2026-03-01T09:00:00+00:00'];
        yield 'ISO with Z and fraction' => ['2026-03-01T09:00:00.250Z', '2026-03-01T09:00:00.250+00:00'];
        yield 'ISO without zone is UTC' => ['2026-03-01 09:00:00', '2026-03-01T09:00:00+00:00'];
        yield 'date only' => ['2026-03-01', '2026-03-01T00:00:00+00:00'];
        yield 'HTTP date' => ['Sun, 01 Mar 2026 09:00:00 GMT', '2026-03-01T09:00:00+00:00'];
        yield 'delta seconds' => ['30', '2026-01-01T00:00:30+00:00'];
        yield 'fractional delta seconds' => ['1.5', '2026-01-01T00:00:01.500+00:00'];
        yield 'empty' => ['  ', null];
        yield 'garbage' => ['soon', null];
        yield 'relative words are not dates' => ['tomorrow', null];
        yield 'infinite' => ['1e999', null];
    }

    #[DataProvider('retryAfterValues')]
    public function testParsesRetryAfter(string $value, ?string $expected): void
    {
        $now = new \DateTimeImmutable('2026-01-01T00:00:00Z');
        $parsed = RateLimit::parseRetryAfter($value, $now);
        if ($expected === null) {
            self::assertNull($parsed);

            return;
        }
        self::assertNotNull($parsed);
        self::assertSame(
            (new \DateTimeImmutable($expected))->format('U.u'),
            $parsed->format('U.u'),
        );
    }
}
