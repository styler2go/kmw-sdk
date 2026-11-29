<?php

declare(strict_types=1);

namespace Kmw\Sdk\Resource;

use Kmw\Sdk\Exception\InvalidArgumentException;
use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Internal\Args;
use Kmw\Sdk\Internal\HttpClient;
use Kmw\Sdk\Internal\Json;
use Kmw\Sdk\Location;
use Kmw\Sdk\Shapes;

/**
 * Weather stations and their measurements: `$client->stations`.
 *
 * Station values are **always metric** regardless of the client's `units`,
 * and wind speeds are in **knots** (see `Units::knotsToKmh()`).
 *
 * @phpstan-import-type StationInformation from Shapes
 * @phpstan-import-type StationLatest from Shapes
 * @phpstan-import-type StationObservations from Shapes
 */
final class StationsResource
{
    /**
     * Largest search radius (km) the API accepted in tests. Larger radii are
     * answered with HTTP 403 (PermissionDeniedException). The spec does not
     * state this limit and it may depend on the plan, so the SDK does not
     * enforce it; compare against this constant to avoid the 403.
     */
    public const MAX_RADIUS = 25;

    private const TIME_STEPS = ['10min', '1h', '1d'];

    /**
     * @internal Use `$client->stations`.
     */
    public function __construct(private readonly HttpClient $http) {}

    /**
     * Stations near a location, nearest first.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param int|float|null $radius Search radius in km (the API allows at most self::MAX_RADIUS = 25)
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return list<StationInformation>
     *
     * @throws KachelmannException
     */
    public function search(Location|array $location, int|float|null $radius = null, ?float $timeout = null): array
    {
        $raw = Json::expectCollection($this->fetchSearch($location, $radius, $timeout), 'station search');
        $result = [];
        foreach (Json::toObjectList($raw) as $station) {
            $result[] = Json::stationCoordinates($station);
        }

        // Trust boundary: the API's documented shape, normalized above (mirrors the TypeScript SDK's casts).
        /** @var list<StationInformation> $result */
        return $result;
    }

    /**
     * Like search(), but returns the decoded response without normalization.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     *
     * @throws KachelmannException
     */
    public function searchRaw(Location|array $location, int|float|null $radius = null, ?float $timeout = null): mixed
    {
        return $this->fetchSearch($location, $radius, $timeout);
    }

    /**
     * The latest value of each parameter a station measures.
     *
     * @param string $stationId ID from search(), e.g. "10382"
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return StationLatest
     *
     * @throws KachelmannException
     */
    public function latest(string $stationId, ?float $timeout = null): array
    {
        $raw = Json::expectObject($this->fetchLatest($stationId, $timeout), 'latest observations');
        $result = array_replace(self::header($raw), ['data' => Json::toRecordByName($raw['data'] ?? null)]);

        // Trust boundary: the API's documented shape, normalized above (mirrors the TypeScript SDK's casts).
        /** @var StationLatest $result */
        return $result;
    }

    /**
     * Like latest(), but returns the decoded response without normalization.
     *
     * @throws KachelmannException
     */
    public function latestRaw(string $stationId, ?float $timeout = null): mixed
    {
        return $this->fetchLatest($stationId, $timeout);
    }

    /**
     * Observations of a station in chronological order.
     *
     * | `$timeSteps` | Values            | History  |
     * | ------------ | ----------------- | -------- |
     * | `10min`      | raw observations  | 6 hours  |
     * | `1h`         | hourly aggregates | 24 hours |
     * | `1d`         | daily aggregates  | 7 days   |
     *
     * @param string $stationId ID from search()
     * @param '10min'|'1h'|'1d' $timeSteps
     * @param array<string, int|float>|null $threshold Threshold analyses, e.g. `['temp' => 25]`;
     *                                                 results land in each entry's `thresholds`
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return StationObservations
     *
     * @throws KachelmannException
     */
    public function observations(string $stationId, string $timeSteps, ?array $threshold = null, ?float $timeout = null): array
    {
        $raw = Json::expectObject($this->fetchObservations($stationId, $timeSteps, $threshold, $timeout), 'observations');
        $data = [];
        foreach (Json::toObjectList($raw['data'] ?? null) as $entry) {
            $entry['thresholds'] = Json::toRecordByName($entry['thresholds'] ?? null);
            if (\array_key_exists('snowHeight', $entry)) {
                $entry['snowHeight'] = Json::toNumberOrNull($entry['snowHeight']);
            }
            $data[] = $entry;
        }
        $result = array_replace(self::header($raw), ['data' => $data]);

        // Trust boundary: the API's documented shape, normalized above (mirrors the TypeScript SDK's casts).
        /** @var StationObservations $result */
        return $result;
    }

    /**
     * Like observations(), but returns the decoded response without normalization.
     *
     * @param '10min'|'1h'|'1d' $timeSteps
     * @param array<string, int|float>|null $threshold
     *
     * @throws KachelmannException
     */
    public function observationsRaw(string $stationId, string $timeSteps, ?array $threshold = null, ?float $timeout = null): mixed
    {
        return $this->fetchObservations($stationId, $timeSteps, $threshold, $timeout);
    }

    /**
     * @param Location|array<array-key, mixed> $location
     *
     * @throws KachelmannException
     */
    private function fetchSearch(Location|array $location, int|float|null $radius, ?float $timeout): mixed
    {
        $path = '/station/search' . Args::coordinatesPath($location);
        if ($radius !== null && (!is_finite((float) $radius) || $radius < 0)) {
            throw new InvalidArgumentException('radius must be a non-negative number');
        }

        return $this->http->getJson($path, ['radius' => $radius], timeout: $timeout);
    }

    /**
     * @throws KachelmannException
     */
    private function fetchLatest(string $stationId, ?float $timeout): mixed
    {
        return $this->http->getJson(
            '/station/' . Args::segment($stationId, 'stationId') . '/observations/latest',
            timeout: $timeout,
        );
    }

    /**
     * @param array<array-key, mixed>|null $threshold
     *
     * @throws KachelmannException
     */
    private function fetchObservations(string $stationId, string $timeSteps, ?array $threshold, ?float $timeout): mixed
    {
        $path = '/station/' . Args::segment($stationId, 'stationId') . '/observations/'
            . Args::oneOf($timeSteps, self::TIME_STEPS, 'timeSteps');
        if ($threshold !== null) {
            foreach ($threshold as $name => $value) {
                if (!\is_string($name) || $name === '' || !(\is_int($value) || \is_float($value))) {
                    throw new InvalidArgumentException('threshold must map parameter names to numbers, e.g. [\'temp\' => 25]');
                }
            }
        }

        return $this->http->getJson($path, ['threshold' => $threshold], timeout: $timeout);
    }

    /**
     * Station fields with lat, lon and ele converted to numbers.
     *
     * @param array<array-key, mixed> $raw
     *
     * @return array<array-key, mixed>
     */
    private static function header(array $raw): array
    {
        $raw['lat'] = Json::toNumberOrNull($raw['lat'] ?? null);
        $raw['lon'] = Json::toNumberOrNull($raw['lon'] ?? null);
        $raw['ele'] = Json::toNumberOrNull($raw['ele'] ?? null);

        return $raw;
    }
}
