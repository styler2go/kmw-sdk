<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Unit;

use Kmw\Sdk\Exception\InvalidArgumentException;
use Kmw\Sdk\Internal\Args;
use Kmw\Sdk\Internal\Query;
use Kmw\Sdk\Units;
use Kmw\Sdk\WmoCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EncodingTest extends TestCase
{
    /**
     * @return iterable<string, array{int|float, string}>
     */
    public static function numbers(): iterable
    {
        yield 'int' => [7, '7'];
        yield 'negative int' => [-12, '-12'];
        yield 'integral float' => [52.0, '52'];
        yield 'negative zero' => [-0.0, '0'];
        yield 'decimal' => [13.405, '13.405'];
        yield 'shortest round trip' => [0.1 + 0.2, '0.30000000000000004'];
        yield 'small, no exponent' => [0.00001, '0.00001'];
        yield 'large, no exponent' => [1e20, '100000000000000000000'];
    }

    #[DataProvider('numbers')]
    public function testFormatsNumbersForUrls(int|float $value, string $expected): void
    {
        self::assertSame($expected, Args::number($value));
    }

    public function testRejectsNonFiniteNumbers(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Args::number(\NAN);
    }

    public function testBuildsBracketQueries(): void
    {
        self::assertSame('', Query::build(['a' => null]));
        self::assertSame(
            '?threshold%5Btemp%5D=0.1&threshold%5Bwind%20gust%5D=10&comparedYear%5B0%5D=2025&flag=true&q=a%2Fb%20c',
            Query::build([
                'threshold' => ['temp' => 0.1, 'wind gust' => 10],
                'comparedYear' => [2025],
                'skip' => null,
                'flag' => true,
                'q' => 'a/b c',
            ]),
        );
    }

    public function testEncodesPathSegments(): void
    {
        self::assertSame('a%2Fb%20c%3F', Args::segment('a/b c?', 'stationId'));
        $this->expectException(InvalidArgumentException::class);
        Args::segment('', 'stationId');
    }

    public function testCoordinatePath(): void
    {
        self::assertSame('/52.52/13.405', Args::coordinatesPath(['lat' => 52.52, 'lon' => 13.405]));
        self::assertSame('/0/-180', Args::coordinatesPath(['lat' => -0.0, 'lng' => -180]));
    }

    public function testUnitHelpers(): void
    {
        self::assertSame(18.52, Units::knotsToKmh(10));
        self::assertSame(68.0, Units::celsiusToFahrenheit(20));
        self::assertSame(1.0, Units::inchToMm(0.03937007874015748, 3));
        self::assertSame(WmoCategory::Thunderstorm, Units::classifyWmoCode(95));
        self::assertNull(Units::classifyWmoCode(1000));
    }
}
