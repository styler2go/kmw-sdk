<?php

declare(strict_types=1);

namespace Kmw\Sdk\Resource;

use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Location;
use Kmw\Sdk\Shapes;

/**
 * The station search of {@see StationsResource} with the location already
 * set. Access via `$client->location(...)->stations`.
 *
 * @phpstan-import-type StationInformation from Shapes
 */
final readonly class LocationStations
{
    /** @internal */
    public function __construct(private StationsResource $stations, private Location $location) {}

    /**
     * @param int|float|null $radius Search radius in km, see {@see StationsResource::MAX_RADIUS}
     *
     * @return list<StationInformation>
     *
     * @throws KachelmannException
     */
    public function search(int|float|null $radius = null, ?float $timeout = null): array
    {
        return $this->stations->search($this->location, $radius, $timeout);
    }

    /**
     * @param int|float|null $radius Search radius in km
     *
     * @throws KachelmannException
     */
    public function searchRaw(int|float|null $radius = null, ?float $timeout = null): mixed
    {
        return $this->stations->searchRaw($this->location, $radius, $timeout);
    }
}
