<?php

declare(strict_types=1);

namespace Kmw\Sdk\Resource;

use Kmw\Sdk\Exception\InvalidArgumentException;
use Kmw\Sdk\Exception\InvalidResponseException;
use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Internal\Args;
use Kmw\Sdk\Internal\HttpClient;
use Kmw\Sdk\Internal\Json;
use Kmw\Sdk\Shapes;

/**
 * **Experimental** community weather photos: `$client->photos`.
 *
 * These endpoints power the weather photos on kachelmannwetter.com and are
 * not part of the documented v02 API; they may change without notice. They
 * are public, so no credentials are sent.
 *
 * Photos are licensed to Kachelmann GmbH and contain personal data (uploader
 * names, locations). Respect the photographers' rights and data protection
 * law when you store or display them.
 *
 * @phpstan-import-type WeatherPhoto from Shapes
 */
final class PhotosResource
{
    private const BASE = '/community/weatherphotos';
    private const WIND_UNITS = ['kmh', 'mph', 'knot', 'mps'];

    /**
     * @internal Use `$client->photos`.
     */
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Number of photos per day.
     *
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return array<string, int> Keyed by date (`YYYY-MM-DD`)
     *
     * @throws KachelmannException
     */
    public function counts(?float $timeout = null): array
    {
        $raw = self::expectSuccess(
            $this->http->getJson(self::BASE . '/counts', auth: 'none', timeout: $timeout),
            'photo counts',
        );
        $result = Json::expectObject($raw['counts'] ?? null, 'photo counts');

        // Trust boundary: shape observed on the website (mirrors the TypeScript SDK's casts).
        /** @var array<string, int> $result */
        return $result;
    }

    /**
     * Photos taken between two dates (inclusive).
     *
     * @param string|\DateTimeInterface $from `YYYY-MM-DD`, or a date-time whose calendar date
     *                                        (in its own time zone) is used
     * @param string|\DateTimeInterface $to Same format as `$from`
     * @param 'kmh'|'mph'|'knot'|'mps'|null $windUnit Wind speed unit of the attached weather data
     * @param 'metric'|'imperial'|null $units Length units of the attached weather data
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return list<WeatherPhoto>
     *
     * @throws KachelmannException
     */
    public function list(
        string|\DateTimeInterface $from,
        string|\DateTimeInterface $to,
        ?string $windUnit = null,
        ?string $units = null,
        ?float $timeout = null,
    ): array {
        $query = [
            'startDate' => self::date($from, 'from'),
            'endDate' => self::date($to, 'to'),
            'format' => 'geojson',
            'windUnit' => $windUnit === null ? null : Args::oneOf($windUnit, self::WIND_UNITS, 'windUnit'),
            'lengthUnit' => $units === null ? null : (Args::units($units) === 'imperial' ? 'anglo' : 'metrisch'),
        ];
        $raw = Json::expectObject(
            $this->http->getJson(self::BASE . '/list', $query, auth: 'none', timeout: $timeout),
            'photo list',
        );
        $result = [];
        foreach (Json::toList($raw['features'] ?? null) as $feature) {
            if (\is_array($feature) && isset($feature['properties']) && \is_array($feature['properties'])) {
                $result[] = $feature['properties'];
            }
        }

        // Trust boundary: shape observed on the website, normalized above (mirrors the TypeScript SDK's casts).
        /** @var list<WeatherPhoto> $result */
        return $result;
    }

    /**
     * A single photo, with its upload time.
     *
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return WeatherPhoto
     *
     * @throws KachelmannException
     */
    public function get(string $id, ?float $timeout = null): array
    {
        $raw = self::expectSuccess(
            $this->http->getJson(self::BASE . '/' . Args::segment($id, 'id'), auth: 'none', timeout: $timeout),
            'photo',
        );
        $result = Json::expectObject($raw['photo'] ?? null, 'photo');

        // Trust boundary: shape observed on the website (mirrors the TypeScript SDK's casts).
        /** @var WeatherPhoto $result */
        return $result;
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws InvalidResponseException
     */
    private static function expectSuccess(mixed $value, string $what): array
    {
        $raw = Json::expectObject($value, $what);
        $status = $raw['status'] ?? null;
        if ($status !== 'success') {
            $shown = \is_string($status) ? $status : (json_encode($status) ?: get_debug_type($status));

            throw new InvalidResponseException(\sprintf('Unexpected %s response: status %s', $what, $shown));
        }

        return $raw;
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function date(string|\DateTimeInterface $value, string $name): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw new InvalidArgumentException($name . ' must be a YYYY-MM-DD string or a DateTimeInterface');
        }

        return $value;
    }
}
