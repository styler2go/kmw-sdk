<?php

declare(strict_types=1);

namespace Kmw\Sdk;

use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Resource\LocationForecast;
use Kmw\Sdk\Resource\LocationStations;
use Kmw\Sdk\Resource\LocationTools;

/**
 * Every location-based endpoint for one fixed location. Created by
 * {@see Kachelmann::location()}; the methods mirror the client's methods
 * without the location argument and send the same requests.
 *
 * ```php
 * $berlin = $client->location(['lat' => 52.52, 'lon' => 13.41]);
 * $current = $berlin->current();
 * $days = $berlin->forecast->threeDay();
 * ```
 *
 * @phpstan-import-type CurrentWeather from Shapes
 */
final readonly class LocationClient
{
    public LocationForecast $forecast;

    public LocationStations $stations;

    public LocationTools $tools;

    /** @internal Use {@see Kachelmann::location()}. */
    public function __construct(
        private Kachelmann $client,
        public Location $coordinates,
    ) {
        $this->forecast = new LocationForecast($client->forecast, $coordinates);
        $this->stations = new LocationStations($client->stations, $coordinates);
        $this->tools = new LocationTools($client->tools, $coordinates);
    }

    /**
     * {@see Kachelmann::current()} for this location.
     *
     * @param 'metric'|'imperial'|null $units
     *
     * @return CurrentWeather
     *
     * @throws KachelmannException
     */
    public function current(?string $units = null, ?float $timeout = null): array
    {
        return $this->client->current($this->coordinates, $units, $timeout);
    }

    /**
     * {@see Kachelmann::currentRaw()} for this location.
     *
     * @param 'metric'|'imperial'|null $units
     *
     * @throws KachelmannException
     */
    public function currentRaw(?string $units = null, ?float $timeout = null): mixed
    {
        return $this->client->currentRaw($this->coordinates, $units, $timeout);
    }
}
