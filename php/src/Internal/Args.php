<?php

declare(strict_types=1);

namespace Kmw\Sdk\Internal;

use Kmw\Sdk\Exception\InvalidArgumentException;
use Kmw\Sdk\Location;

/**
 * Argument validation and URL building blocks. Everything here throws
 * InvalidArgumentException before a request is sent.
 *
 * @internal
 */
final class Args
{
    private function __construct()
    {
    }

    /**
     * `/<lat>/<lon>` for a location.
     *
     * @param Location|array<array-key, mixed> $location
     *
     * @throws InvalidArgumentException
     */
    public static function coordinatesPath(Location|array $location): string
    {
        $location = Location::from($location);

        return '/' . self::number($location->lat) . '/' . self::number($location->lon);
    }

    /**
     * Encodes a path segment and rejects empty values.
     *
     * @throws InvalidArgumentException
     */
    public static function segment(string|int $value, string $name): string
    {
        $text = trim((string) $value);
        if ($text === '') {
            throw new InvalidArgumentException($name . ' must not be empty');
        }

        return rawurlencode($text);
    }

    /**
     * Throws unless the value is one of `$allowed`.
     *
     * @template T of string
     *
     * @param list<T> $allowed
     *
     * @return T
     *
     * @throws InvalidArgumentException
     */
    public static function oneOf(string $value, array $allowed, string $name): string
    {
        foreach ($allowed as $candidate) {
            if ($candidate === $value) {
                return $candidate;
            }
        }

        throw new InvalidArgumentException(\sprintf('%s must be one of %s, got %s', $name, implode(', ', $allowed), $value));
    }

    /**
     * Validates a system of units.
     *
     * @return 'metric'|'imperial'
     *
     * @throws InvalidArgumentException
     */
    public static function units(string $value): string
    {
        return match ($value) {
            'metric' => 'metric',
            'imperial' => 'imperial',
            default => throw new InvalidArgumentException(\sprintf('units must be "metric" or "imperial", got %s', $value)),
        };
    }

    /**
     * Formats a number for a URL: integers without a decimal point, no
     * exponent notation, `-0` as `0`.
     */
    public static function number(int|float $value): string
    {
        if (\is_int($value)) {
            return (string) $value;
        }
        if (!is_finite($value)) {
            throw new InvalidArgumentException('Numbers in requests must be finite');
        }
        if ($value === 0.0) {
            return '0';
        }
        if (floor($value) === $value && abs($value) < 1e15) {
            return \sprintf('%.0F', $value);
        }
        $text = var_export($value, true);
        if (stripos($text, 'e') !== false) {
            $text = rtrim(rtrim(\sprintf('%.20F', $value), '0'), '.');
        }

        return $text;
    }
}
