<?php

declare(strict_types=1);

namespace Kmw\Sdk\Resource;

use Kmw\Sdk\Exception\InvalidArgumentException;
use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Internal\Args;
use Kmw\Sdk\Internal\HttpClient;
use Kmw\Sdk\Internal\Json;
use Kmw\Sdk\Shapes;

/**
 * **Experimental** climate time series: `$client->experimental->climate`.
 *
 * These endpoints power the climate charts on kachelmannwetter.com and are
 * not part of the documented v02 API. They may change or disappear without
 * notice, and not every API plan may be allowed to use them (a 403 raises
 * PermissionDeniedException). Responses are passed through largely as the API
 * returns them, including snake_case keys.
 *
 * Parameters (`$param`): `tlmean` mean air temperature (°C), `rrsum`
 * precipitation sum (mm), `shsum` sunshine duration (h).
 *
 * @phpstan-import-type ClimateStationList from Shapes
 * @phpstan-import-type ClimateSearchResult from Shapes
 * @phpstan-import-type ClimateStation from Shapes
 * @phpstan-import-type ClimateStripes from Shapes
 * @phpstan-import-type ClimateHeatmap from Shapes
 * @phpstan-import-type ClimateSpaghetti from Shapes
 */
final class ClimateResource
{
    private const BASE = '/_frontend';
    private const PARAMETERS = ['tlmean', 'rrsum', 'shsum'];
    private const TYPES = ['absolute', 'difference'];
    private const SEASONS = ['spring', 'summer', 'autumn', 'winter'];
    private const MAX_COMPARED_YEARS = 5;

    /**
     * @internal Use `$client->experimental->climate`.
     */
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Climate stations of a country, plus large cities for orientation.
     *
     * @param string $country ISO 3166-1 alpha-2 code, e.g. "DE"
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return ClimateStationList
     *
     * @throws KachelmannException
     */
    public function stations(string $country, ?float $timeout = null): array
    {
        if (preg_match('/^[A-Za-z]{2}$/D', $country) !== 1) {
            throw new InvalidArgumentException('country must be an ISO 3166-1 alpha-2 code, e.g. "DE"');
        }
        $raw = Json::expectObject(
            $this->http->getJson(self::BASE . '/v2/climate/map', ['country' => strtoupper($country)], timeout: $timeout),
            'climate stations',
        );
        $result = [
            'stations' => Json::toList($raw['stations'] ?? null),
            'cities' => Json::toList($raw['cities'] ?? null),
        ];

        // Trust boundary: shapes observed on the website, normalized above (mirrors the TypeScript SDK's casts).
        /** @var ClimateStationList $result */
        return $result;
    }

    /**
     * Climate stations matching a station or place name.
     *
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return list<ClimateSearchResult>
     *
     * @throws KachelmannException
     */
    public function search(string $query, ?float $timeout = null): array
    {
        $query = trim($query);
        if ($query === '') {
            throw new InvalidArgumentException('query must not be empty');
        }
        $result = Json::toList(Json::expectCollection(
            $this->http->getJson(self::BASE . '/climate/search', ['query' => $query], timeout: $timeout),
            'climate search',
        ));

        // Trust boundary: shapes observed on the website, normalized above (mirrors the TypeScript SDK's casts).
        /** @var list<ClimateSearchResult> $result */
        return $result;
    }

    /**
     * Details of a climate station: available charts, parameters, reference
     * periods and records.
     *
     * @param string $stationId Climate station ID, e.g. "dwd-00000"
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return ClimateStation
     *
     * @throws KachelmannException
     */
    public function station(string $stationId, ?float $timeout = null): array
    {
        $result = Json::expectObject(
            $this->http->getJson(self::BASE . '/climate/' . Args::segment($stationId, 'stationId'), timeout: $timeout),
            'climate station',
        );

        // Trust boundary: shapes observed on the website (mirrors the TypeScript SDK's casts).
        /** @var ClimateStation $result */
        return $result;
    }

    /**
     * "Warming stripes": one value per year (or per season of each year).
     * Each `matrix` row is `[year, categoryIndex, value]`.
     *
     * @param 'tlmean'|'rrsum'|'shsum' $param
     * @param 'byYear'|'bySeason' $by
     * @param 'spring'|'summer'|'autumn'|'winter'|null $season Season for `bySeason`
     * @param int|null $start First year
     * @param int|null $end Last year
     * @param string|null $reference Reference period, e.g. "1961-1990"
     * @param 'absolute'|'difference'|null $type Absolute values or the difference to the reference
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return ClimateStripes
     *
     * @throws KachelmannException
     */
    public function stripes(
        string $stationId,
        string $param,
        string $by = 'byYear',
        ?string $season = null,
        ?int $start = null,
        ?int $end = null,
        ?string $reference = null,
        ?string $type = null,
        ?float $timeout = null,
    ): array {
        $by = Args::oneOf($by, ['byYear', 'bySeason'], 'by');
        $extra = ['seasons' => $season === null ? null : Args::oneOf($season, self::SEASONS, 'season')];
        $raw = $this->chart($stationId, 'stripes/' . $by, $param, $start, $end, $reference, $type, $extra, $timeout);
        $result = array_replace($raw, [
            'categories' => Json::toList($raw['categories'] ?? null),
            'matrix' => Json::toList($raw['matrix'] ?? null),
        ]);

        // Trust boundary: shapes observed on the website, normalized above (mirrors the TypeScript SDK's casts).
        /** @var ClimateStripes $result */
        return $result;
    }

    /**
     * Heatmap of monthly, seasonal and yearly values. Matrix rows are
     * `[year, month 1–12, value]`, `[year, season 0–3, value]` and `[year, 1, value]`.
     *
     * @param 'tlmean'|'rrsum'|'shsum' $param
     * @param 'byYear'|'byMonth' $by
     * @param int|null $year Year for `byMonth`
     * @param 'absolute'|'difference'|null $type
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return ClimateHeatmap
     *
     * @throws KachelmannException
     */
    public function heatmap(
        string $stationId,
        string $param,
        string $by = 'byYear',
        ?int $year = null,
        ?int $start = null,
        ?int $end = null,
        ?string $reference = null,
        ?string $type = null,
        ?float $timeout = null,
    ): array {
        $by = Args::oneOf($by, ['byYear', 'byMonth'], 'by');
        $result = $this->chart($stationId, 'heatmap/' . $by, $param, $start, $end, $reference, $type, ['year' => $year], $timeout);

        // Trust boundary: shapes observed on the website (mirrors the TypeScript SDK's casts).
        /** @var ClimateHeatmap $result */
        return $result;
    }

    /**
     * Daily values of every year as one line each ("spaghetti plot"), plus the
     * reference period. Points are `[dayOfYear, value]`.
     *
     * @param 'tlmean'|'rrsum'|'shsum' $param
     * @param list<int>|null $comparedYears Years to highlight, at most 5
     * @param 'absolute'|'difference'|null $type
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return ClimateSpaghetti
     *
     * @throws KachelmannException
     */
    public function spaghetti(
        string $stationId,
        string $param,
        ?array $comparedYears = null,
        ?int $start = null,
        ?int $end = null,
        ?string $reference = null,
        ?string $type = null,
        ?float $timeout = null,
    ): array {
        if ($comparedYears !== null && \count($comparedYears) > self::MAX_COMPARED_YEARS) {
            throw new InvalidArgumentException(\sprintf('comparedYears accepts at most %d years', self::MAX_COMPARED_YEARS));
        }
        $raw = $this->chart($stationId, 'spaghetti/daily', $param, $start, $end, $reference, $type, ['comparedYear' => $comparedYears], $timeout);
        $result = array_replace($raw, ['series' => Json::toList($raw['series'] ?? null)]);

        // Trust boundary: shapes observed on the website, normalized above (mirrors the TypeScript SDK's casts).
        /** @var ClimateSpaghetti $result */
        return $result;
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<array-key, mixed>
     *
     * @throws KachelmannException
     */
    private function chart(
        string $stationId,
        string $chart,
        string $param,
        ?int $start,
        ?int $end,
        ?string $reference,
        ?string $type,
        array $extra,
        ?float $timeout,
    ): array {
        $path = self::BASE . '/climate/' . Args::segment($stationId, 'stationId') . '/' . $chart;
        $query = [
            'param' => Args::oneOf($param, self::PARAMETERS, 'param'),
            'start' => $start,
            'end' => $end,
            'reference' => $reference,
            'type' => $type === null ? null : Args::oneOf($type, self::TYPES, 'type'),
        ] + $extra;

        return Json::expectObject($this->http->getJson($path, $query, timeout: $timeout), 'climate ' . $chart);
    }
}
