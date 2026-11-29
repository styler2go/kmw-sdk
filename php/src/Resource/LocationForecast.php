<?php

declare(strict_types=1);

namespace Kmw\Sdk\Resource;

use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Location;
use Kmw\Sdk\Shapes;

/**
 * {@see ForecastResource} with the location already set. Access via
 * `$client->location(...)->forecast`.
 *
 * @phpstan-import-type StandardForecast from Shapes
 * @phpstan-import-type AdvancedForecast from Shapes
 * @phpstan-import-type ThreeDayForecast from Shapes
 * @phpstan-import-type Trend14Days from Shapes
 */
final readonly class LocationForecast
{
    /** @internal */
    public function __construct(private ForecastResource $forecast, private Location $location) {}

    /**
     * @param '1h'|'3h'|'6h' $timeSteps
     * @param 'metric'|'imperial'|null $units
     *
     * @return StandardForecast
     *
     * @throws KachelmannException
     */
    public function standard(string $timeSteps, ?string $units = null, ?float $timeout = null): array
    {
        return $this->forecast->standard($this->location, $timeSteps, $units, $timeout);
    }

    /**
     * @param '1h'|'3h'|'6h' $timeSteps
     * @param 'metric'|'imperial'|null $units
     *
     * @throws KachelmannException
     */
    public function standardRaw(string $timeSteps, ?string $units = null, ?float $timeout = null): mixed
    {
        return $this->forecast->standardRaw($this->location, $timeSteps, $units, $timeout);
    }

    /**
     * @param '1h'|'3h'|'6h' $timeSteps
     * @param 'metric'|'imperial'|null $units
     *
     * @return AdvancedForecast
     *
     * @throws KachelmannException
     */
    public function advanced(string $timeSteps, ?string $units = null, ?float $timeout = null): array
    {
        return $this->forecast->advanced($this->location, $timeSteps, $units, $timeout);
    }

    /**
     * @param '1h'|'3h'|'6h' $timeSteps
     * @param 'metric'|'imperial'|null $units
     *
     * @throws KachelmannException
     */
    public function advancedRaw(string $timeSteps, ?string $units = null, ?float $timeout = null): mixed
    {
        return $this->forecast->advancedRaw($this->location, $timeSteps, $units, $timeout);
    }

    /**
     * @param 'metric'|'imperial'|null $units
     *
     * @return ThreeDayForecast
     *
     * @throws KachelmannException
     */
    public function threeDay(?string $units = null, ?int $minDays = null, ?string $model = null, ?float $timeout = null): array
    {
        return $this->forecast->threeDay($this->location, $units, $minDays, $model, $timeout);
    }

    /**
     * @param 'metric'|'imperial'|null $units
     *
     * @throws KachelmannException
     */
    public function threeDayRaw(?string $units = null, ?int $minDays = null, ?string $model = null, ?float $timeout = null): mixed
    {
        return $this->forecast->threeDayRaw($this->location, $units, $minDays, $model, $timeout);
    }

    /**
     * @param 'metric'|'imperial'|null $units
     *
     * @return Trend14Days
     *
     * @throws KachelmannException
     */
    public function trend14Days(?string $units = null, ?float $timeout = null): array
    {
        return $this->forecast->trend14Days($this->location, $units, $timeout);
    }

    /**
     * @param 'metric'|'imperial'|null $units
     *
     * @throws KachelmannException
     */
    public function trend14DaysRaw(?string $units = null, ?float $timeout = null): mixed
    {
        return $this->forecast->trend14DaysRaw($this->location, $units, $timeout);
    }
}
