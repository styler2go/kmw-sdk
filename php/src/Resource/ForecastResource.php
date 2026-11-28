<?php

declare(strict_types=1);

namespace Kmw\Sdk\Resource;

use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Internal\Args;
use Kmw\Sdk\Internal\HttpClient;
use Kmw\Sdk\Internal\Json;
use Kmw\Sdk\Location;
use Kmw\Sdk\Shapes;

/**
 * Point forecasts: `$client->forecast`.
 *
 * Values follow the client's `units` unless a call passes its own. Wind speeds
 * are in **m/s** (metric) or mph (imperial), see `Units::mpsToKmh()`.
 *
 * `$timeSteps` sets resolution and horizon: `1h` up to 24 hours, `3h` up to
 * 120 hours, `6h` up to 240 hours.
 *
 * @phpstan-import-type StandardForecast from Shapes
 * @phpstan-import-type AdvancedForecast from Shapes
 * @phpstan-import-type ThreeDayForecast from Shapes
 * @phpstan-import-type Trend14Days from Shapes
 */
final class ForecastResource
{
    private const TIME_STEPS = ['1h', '3h', '6h'];

    /**
     * @param 'metric'|'imperial' $units
     *
     * @internal Use `$client->forecast`.
     */
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $units,
    ) {
    }

    /**
     * Standard parameter package: temperature, wind, clouds, sunshine,
     * precipitation and snow.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param '1h'|'3h'|'6h' $timeSteps
     * @param 'metric'|'imperial'|null $units Overrides the client's units for this call
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return StandardForecast
     *
     * @throws KachelmannException
     */
    public function standard(Location|array $location, string $timeSteps, ?string $units = null, ?float $timeout = null): array
    {
        $units = $this->resolveUnits($units);
        $raw = Json::expectObject($this->fetchSeries($location, 'standard', $timeSteps, $units, $timeout), 'standard forecast');
        $result = array_replace($raw, ['systemOfUnits' => $raw['systemOfUnits'] ?? $units, 'data' => Json::toList($raw['data'] ?? null)]);

        // Trust boundary: the API's documented shape, normalized above (mirrors the TypeScript SDK's casts).
        /** @var StandardForecast $result */
        return $result;
    }

    /**
     * Like standard(), but returns the decoded response without normalization.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param '1h'|'3h'|'6h' $timeSteps
     * @param 'metric'|'imperial'|null $units
     *
     * @throws KachelmannException
     */
    public function standardRaw(Location|array $location, string $timeSteps, ?string $units = null, ?float $timeout = null): mixed
    {
        return $this->fetchSeries($location, 'standard', $timeSteps, $this->resolveUnits($units), $timeout);
    }

    /**
     * Advanced parameter package: everything of standard() plus minimum and
     * maximum temperatures, cloud layers, global radiation, precipitation sums,
     * snow amounts, WMO code and weather symbol.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param '1h'|'3h'|'6h' $timeSteps
     * @param 'metric'|'imperial'|null $units Overrides the client's units for this call
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return AdvancedForecast
     *
     * @throws KachelmannException
     */
    public function advanced(Location|array $location, string $timeSteps, ?string $units = null, ?float $timeout = null): array
    {
        $units = $this->resolveUnits($units);
        $raw = Json::expectObject($this->fetchSeries($location, 'advanced', $timeSteps, $units, $timeout), 'advanced forecast');
        $result = array_replace($raw, ['systemOfUnits' => $raw['systemOfUnits'] ?? $units, 'data' => Json::toList($raw['data'] ?? null)]);

        // Trust boundary: the API's documented shape, normalized above (mirrors the TypeScript SDK's casts).
        /** @var AdvancedForecast $result */
        return $result;
    }

    /**
     * Like advanced(), but returns the decoded response without normalization.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param '1h'|'3h'|'6h' $timeSteps
     * @param 'metric'|'imperial'|null $units
     *
     * @throws KachelmannException
     */
    public function advancedRaw(Location|array $location, string $timeSteps, ?string $units = null, ?float $timeout = null): mixed
    {
        return $this->fetchSeries($location, 'advanced', $timeSteps, $this->resolveUnits($units), $timeout);
    }

    /**
     * Daily summaries for three days, each split into night, morning,
     * afternoon and evening.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param 'metric'|'imperial'|null $units Overrides the client's units for this call
     * @param int|null $minDays Minimum number of days to return
     * @param string|null $model Forecast model, e.g. "ICON-D2"; omit to let the API choose
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return ThreeDayForecast
     *
     * @throws KachelmannException
     */
    public function threeDay(
        Location|array $location,
        ?string $units = null,
        ?int $minDays = null,
        ?string $model = null,
        ?float $timeout = null,
    ): array {
        $units = $this->resolveUnits($units);
        $raw = Json::expectObject($this->fetchThreeDay($location, $units, $minDays, $model, $timeout), '3-day forecast');
        $days = [];
        foreach (Json::toObjectList($raw['data'] ?? null) as $day) {
            $day = self::withRisks($day);
            $day['timeOfDay'] = array_map(self::withRisks(...), Json::toObjectList($day['timeOfDay'] ?? null));
            $days[] = $day;
        }
        $result = array_replace($raw, ['systemOfUnits' => $raw['systemOfUnits'] ?? $units, 'data' => $days]);

        // Trust boundary: the API's documented shape, normalized above (mirrors the TypeScript SDK's casts).
        /** @var ThreeDayForecast $result */
        return $result;
    }

    /**
     * Like threeDay(), but returns the decoded response without normalization.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param 'metric'|'imperial'|null $units
     *
     * @throws KachelmannException
     */
    public function threeDayRaw(
        Location|array $location,
        ?string $units = null,
        ?int $minDays = null,
        ?string $model = null,
        ?float $timeout = null,
    ): mixed {
        return $this->fetchThreeDay($location, $this->resolveUnits($units), $minDays, $model, $timeout);
    }

    /**
     * Daily trend for 14 days, with the range across the models used.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param 'metric'|'imperial'|null $units Overrides the client's units for this call
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return Trend14Days
     *
     * @throws KachelmannException
     */
    public function trend14Days(Location|array $location, ?string $units = null, ?float $timeout = null): array
    {
        $units = $this->resolveUnits($units);
        $raw = Json::expectObject($this->fetchTrend($location, $units, $timeout), '14-day trend');
        $data = array_map(self::withRisks(...), Json::toObjectList($raw['data'] ?? null));
        $result = array_replace($raw, ['systemOfUnits' => $raw['systemOfUnits'] ?? $units, 'data' => $data]);

        // Trust boundary: the API's documented shape, normalized above (mirrors the TypeScript SDK's casts).
        /** @var Trend14Days $result */
        return $result;
    }

    /**
     * Like trend14Days(), but returns the decoded response without normalization.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param 'metric'|'imperial'|null $units
     *
     * @throws KachelmannException
     */
    public function trend14DaysRaw(Location|array $location, ?string $units = null, ?float $timeout = null): mixed
    {
        return $this->fetchTrend($location, $this->resolveUnits($units), $timeout);
    }

    /**
     * @param Location|array<array-key, mixed> $location
     *
     * @throws KachelmannException
     */
    private function fetchSeries(Location|array $location, string $kind, string $timeSteps, string $units, ?float $timeout): mixed
    {
        $path = '/forecast' . Args::coordinatesPath($location) . '/' . $kind . '/'
            . Args::oneOf($timeSteps, self::TIME_STEPS, 'timeSteps');

        return $this->http->getJson($path, ['units' => $units], timeout: $timeout);
    }

    /**
     * @param Location|array<array-key, mixed> $location
     *
     * @throws KachelmannException
     */
    private function fetchThreeDay(Location|array $location, string $units, ?int $minDays, ?string $model, ?float $timeout): mixed
    {
        return $this->http->getJson(
            '/forecast' . Args::coordinatesPath($location) . '/3day',
            ['units' => $units, 'minDays' => $minDays, 'model' => $model],
            accept: 'application/vnd.kmw.v2+json',
            timeout: $timeout,
        );
    }

    /**
     * @param Location|array<array-key, mixed> $location
     *
     * @throws KachelmannException
     */
    private function fetchTrend(Location|array $location, string $units, ?float $timeout): mixed
    {
        return $this->http->getJson(
            '/forecast' . Args::coordinatesPath($location) . '/trend14days',
            ['units' => $units],
            timeout: $timeout,
        );
    }

    /**
     * @return 'metric'|'imperial'
     */
    private function resolveUnits(?string $units): string
    {
        return $units === null ? $this->units : Args::units($units);
    }

    /**
     * @param array<array-key, mixed> $item
     *
     * @return array<array-key, mixed>
     */
    private static function withRisks(array $item): array
    {
        $item['risks'] = Json::toList($item['risks'] ?? null);

        return $item;
    }
}
