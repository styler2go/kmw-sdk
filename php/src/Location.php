<?php

declare(strict_types=1);

namespace Kmw\Sdk;

use Kmw\Sdk\Exception\InvalidArgumentException;

/**
 * A geographic position in decimal degrees (WGS 84).
 *
 * Every method that takes a location also accepts an array with `lat` and
 * either `lon` (as used by this API) or `lng` (as used by Google Maps,
 * Leaflet and Mapbox):
 *
 * ```php
 * $client->current(new Location(lat: 50.1, lon: 8.7));
 * $client->current(['lat' => 50.1, 'lon' => 8.7]);
 * $client->current(['lat' => 50.1, 'lng' => 8.7]);
 * ```
 */
final readonly class Location
{
    /**
     * @param float $lat Latitude, −90 … 90
     * @param float $lon Longitude, −180 … 180
     *
     * @throws InvalidArgumentException if a coordinate is out of range or not finite
     */
    public function __construct(
        public float $lat,
        public float $lon,
    ) {
        if (!is_finite($lat) || $lat < -90 || $lat > 90) {
            throw new InvalidArgumentException(\sprintf('lat must be a number between -90 and 90, got %s', self::describe($lat)));
        }
        if (!is_finite($lon) || $lon < -180 || $lon > 180) {
            throw new InvalidArgumentException(\sprintf('lon must be a number between -180 and 180, got %s', self::describe($lon)));
        }
    }

    /**
     * Creates a location from a Location or an array with `lat` and `lon` or
     * `lng`. Both `lon` and `lng` may be given if they are equal.
     *
     * @param Location|array<array-key, mixed> $value
     *
     * @throws InvalidArgumentException if the coordinates are missing, not numbers, out of range,
     *                                  or `lon` and `lng` disagree
     */
    public static function from(self|array $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $lat = $value['lat'] ?? null;
        $lon = $value['lon'] ?? null;
        $lng = $value['lng'] ?? null;
        if ($lon !== null && $lng !== null && !self::same($lon, $lng)) {
            throw new InvalidArgumentException(\sprintf(
                'location has both lon (%s) and lng (%s)',
                self::describe($lon),
                self::describe($lng),
            ));
        }
        $longitude = $lon ?? $lng;

        if (!\is_int($lat) && !\is_float($lat)) {
            throw new InvalidArgumentException(\sprintf('lat must be a number between -90 and 90, got %s', self::describe($lat)));
        }
        if (!\is_int($longitude) && !\is_float($longitude)) {
            throw new InvalidArgumentException(\sprintf('lon must be a number between -180 and 180, got %s', self::describe($longitude)));
        }

        return new self((float) $lat, (float) $longitude);
    }

    /** @return array{lat: float, lon: float} */
    public function toArray(): array
    {
        return ['lat' => $this->lat, 'lon' => $this->lon];
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if ((\is_int($a) || \is_float($a)) && (\is_int($b) || \is_float($b))) {
            return (float) $a === (float) $b;
        }

        return $a === $b;
    }

    private static function describe(mixed $value): string
    {
        return match (true) {
            $value === null => 'nothing',
            \is_int($value), \is_float($value) => (string) $value,
            \is_string($value) => '"' . $value . '"',
            \is_bool($value) => $value ? 'true' : 'false',
            default => get_debug_type($value),
        };
    }
}
