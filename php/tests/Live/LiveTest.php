<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Live;

use Kmw\Sdk\Kachelmann;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Opt-in tests against the real API. They use a few requests of your quota.
 *
 *     KACHELMANN_LIVE_TEST=1 KACHELMANN_API_KEY=... composer test:live
 *
 * Without both variables every test is skipped. The key is never printed.
 */
#[Group('live')]
final class LiveTest extends TestCase
{
    private const LOCATION = ['lat' => 52.52, 'lon' => 13.405];

    private Kachelmann $client;

    protected function setUp(): void
    {
        $key = getenv('KACHELMANN_API_KEY');
        if (getenv('KACHELMANN_LIVE_TEST') !== '1' || !\is_string($key) || trim($key) === '') {
            self::markTestSkipped('Live tests need KACHELMANN_LIVE_TEST=1 and KACHELMANN_API_KEY');
        }
        $this->client = new Kachelmann(apiKey: $key, timeout: 20.0, retry: 1);
    }

    public function testStandardForecast(): void
    {
        $forecast = $this->client->forecast->standard(self::LOCATION, '1h');

        self::assertSame('metric', $forecast['systemOfUnits']);
        self::assertNotEmpty($forecast['data']);
        self::assertNotNull($this->client->rateLimit());
    }

    public function testCurrentWeather(): void
    {
        $current = $this->client->current(self::LOCATION);

        self::assertArrayHasKey('data', $current);
    }

    public function testAstronomy(): void
    {
        $astronomy = $this->client->tools->astronomy(self::LOCATION);

        self::assertNotEmpty($astronomy['dailyData']);
    }

    public function testStationSearchAndLatest(): void
    {
        $stations = $this->client->stations->search(self::LOCATION, radius: 20);
        self::assertNotEmpty($stations);

        $latest = $this->client->stations->latest($stations[0]['id']);
        self::assertSame($stations[0]['id'], $latest['stationId']);
    }

    public function testWeatherSymbol(): void
    {
        self::assertStringContainsString('<svg', $this->client->tools->weatherSymbol('sunshine'));
    }
}
