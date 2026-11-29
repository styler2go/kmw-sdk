<?php

declare(strict_types=1);

namespace Kmw\Sdk\Resource;

use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Location;
use Kmw\Sdk\Shapes;

/**
 * The astronomy endpoint of {@see ToolsResource} with the location already
 * set. Access via `$client->location(...)->tools`.
 *
 * @phpstan-import-type Astronomy from Shapes
 */
final readonly class LocationTools
{
    /** @internal */
    public function __construct(private ToolsResource $tools, private Location $location) {}

    /**
     * @return Astronomy
     *
     * @throws KachelmannException
     */
    public function astronomy(?float $timeout = null): array
    {
        return $this->tools->astronomy($this->location, $timeout);
    }

    /** @throws KachelmannException */
    public function astronomyRaw(?float $timeout = null): mixed
    {
        return $this->tools->astronomyRaw($this->location, $timeout);
    }
}
