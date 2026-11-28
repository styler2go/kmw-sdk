<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Live;

use Kmw\Sdk\Exception\AuthenticationException;
use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Exception\PermissionDeniedException;
use Kmw\Sdk\Kachelmann;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Opt-in tests against the real API.
 *
 *     KACHELMANN_LIVE_TEST=1 KACHELMANN_API_KEY=... composer test:live
 *
 * Without both variables every test is skipped. A run makes about 15
 * read-only requests; mind your plan's daily limit. The key is only read
 * from the environment and never printed.
 */
#[Group('live')]
final class LiveTest extends TestCase
{
    /** A public place (Berlin, Alexanderplatz), not anyone's home. */
    private const PLACE = ['lat' => 52.5219, 'lon' => 13.4132];

    private const ENV_VAR = 'KACHELMANN_API_KEY';

    private Kachelmann $client;

    protected function setUp(): void
    {
        $key = getenv(self::ENV_VAR);
        if (getenv('KACHELMANN_LIVE_TEST') !== '1' || !\is_string($key) || trim($key) === '') {
            self::markTestSkipped('Live tests need KACHELMANN_LIVE_TEST=1 and KACHELMANN_API_KEY');
        }
        $this->client = new Kachelmann(apiKey: $key, timeout: 20.0, retry: 1);
    }

    public function testCurrent(): void
    {
        $current = $this->client->current(self::PLACE);

        self::assertSame('metric', $current['systemOfUnits']);
        self::assertNotEmpty($current['data']);
        self::assertGreaterThan(0, $this->client->rateLimit()?->limit);
    }

    public function testStandardAndAdvancedForecast(): void
    {
        $standard = $this->client->forecast->standard(self::PLACE, '3h');
        self::assertNotEmpty($standard['data']);
        self::assertArrayHasKey('temp', $standard['data'][0]);

        $advanced = $this->client->forecast->advanced(self::PLACE, '1h', units: 'imperial');
        self::assertSame('imperial', $advanced['systemOfUnits']);
        self::assertNotEmpty($advanced['data']);
    }

    public function testThreeDayAndTrend14Days(): void
    {
        $threeDay = $this->client->forecast->threeDay(self::PLACE);
        self::assertNotEmpty($threeDay['data']);
        self::assertNotEmpty($threeDay['data'][0]['timeOfDay']);

        $trend = $this->client->forecast->trend14Days(self::PLACE);
        self::assertNotEmpty($trend['data']);
    }

    public function testStationSearchAndLatest(): string
    {
        $stations = $this->client->stations->search(self::PLACE, radius: 25);
        self::assertNotEmpty($stations);
        $station = $stations[0];
        self::assertEqualsWithDelta(self::PLACE['lat'], $station['lat'], 0.5);

        $latest = $this->client->stations->latest($station['id']);
        self::assertSame($station['id'], $latest['stationId']);
        self::assertNotEmpty($latest['data']);

        return $station['id'];
    }

    #[Depends('testStationSearchAndLatest')]
    public function testStationObservations(string $stationId): void
    {
        try {
            $observations = $this->client->stations->observations($stationId, '1h', threshold: ['temp' => 0]);
            self::assertSame($stationId, $observations['stationId']);
        } catch (PermissionDeniedException) {
            // Plans without station history answer 403.
            $this->addToAssertionCount(1);
        }
    }

    public function testAstronomyAndWeatherSymbol(): void
    {
        $astronomy = $this->client->tools->astronomy(self::PLACE);
        self::assertNotEmpty($astronomy['dailyData']);

        self::assertStringContainsString('<svg', $this->client->tools->weatherSymbol('partlycloudy'));
    }

    /** Documents whether the symbol endpoint needs a key. */
    public function testWeatherSymbolWithoutApiKey(): void
    {
        $saved = [$_SERVER[self::ENV_VAR] ?? null, $_ENV[self::ENV_VAR] ?? null, getenv(self::ENV_VAR)];
        unset($_SERVER[self::ENV_VAR], $_ENV[self::ENV_VAR]);
        putenv(self::ENV_VAR);
        try {
            $anonymous = new Kachelmann(timeout: 20.0);
            try {
                $anonymous->tools->weatherSymbol('sunshine');
                $outcome = 'works without a key';
            } catch (KachelmannException $error) {
                $outcome = $error::class;
            }
        } finally {
            [$server, $env, $process] = $saved;
            if ($server !== null) {
                $_SERVER[self::ENV_VAR] = $server;
            }
            if ($env !== null) {
                $_ENV[self::ENV_VAR] = $env;
            }
            if (\is_string($process)) {
                putenv(self::ENV_VAR . '=' . $process);
            }
        }

        fwrite(STDERR, "\nweatherSymbol without key: {$outcome}\n");
        self::assertSame('works without a key', $outcome);
    }

    public function testClimateReportsWhetherCustomerKeysAreAccepted(): void
    {
        try {
            $results = $this->client->experimental->climate->search('Berlin');
            $outcome = \sprintf('accepted (%d results)', \count($results));
        } catch (AuthenticationException|PermissionDeniedException $error) {
            $outcome = \sprintf('rejected (HTTP %d)', $error->getStatus());
        }

        fwrite(STDERR, "\nclimate with customer key: {$outcome}\n");
        self::assertMatchesRegularExpression('/^(accepted|rejected)/', $outcome);
    }

    public function testPhotoCounts(): void
    {
        self::assertNotEmpty($this->client->photos->counts());
    }
}
