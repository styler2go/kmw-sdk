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
 * Astronomy and weather symbols: `$client->tools`.
 *
 * @phpstan-import-type Astronomy from Shapes
 */
final class ToolsResource
{
    /**
     * @internal Use `$client->tools`.
     */
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Sun and moon times for 14 days, starting today.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return Astronomy
     *
     * @throws KachelmannException
     */
    public function astronomy(Location|array $location, ?float $timeout = null): array
    {
        $raw = Json::expectObject($this->astronomyRaw($location, $timeout), 'astronomy');
        $result = array_replace($raw, ['dailyData' => Json::toList($raw['dailyData'] ?? null)]);

        // Trust boundary: the API's documented shape, normalized above (mirrors the TypeScript SDK's casts).
        /** @var Astronomy $result */
        return $result;
    }

    /**
     * Like astronomy(), but returns the decoded response without normalization.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     *
     * @throws KachelmannException
     */
    public function astronomyRaw(Location|array $location, ?float $timeout = null): mixed
    {
        return $this->http->getJson('/tools/astronomy' . Args::coordinatesPath($location), timeout: $timeout);
    }

    /**
     * The SVG image of a weather symbol, e.g. "partlycloudy" or "rain_night".
     * Sends the API key if one is configured, but works without one.
     *
     * @param string $symbol Letters, digits, `_` and `-` only
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return string SVG markup
     *
     * @throws KachelmannException
     */
    public function weatherSymbol(string $symbol, ?float $timeout = null): string
    {
        return $this->http->getText(self::symbolPath($symbol), auth: 'optional', accept: 'image/svg+xml', timeout: $timeout);
    }

    /**
     * The URL of a weather symbol's SVG, e.g. for an `<img>` tag. Sends no
     * request and contains no credentials.
     *
     * @throws InvalidArgumentException
     */
    public function weatherSymbolUrl(string $symbol): string
    {
        return $this->http->url(self::symbolPath($symbol));
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function symbolPath(string $symbol): string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $symbol) !== 1) {
            throw new InvalidArgumentException('Invalid weather symbol: ' . $symbol);
        }

        return '/tools/weatherSymbol/' . $symbol . '.svg';
    }
}
