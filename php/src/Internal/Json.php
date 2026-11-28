<?php

declare(strict_types=1);

namespace Kmw\Sdk\Internal;

use Kmw\Sdk\Exception\InvalidResponseException;

/**
 * Normalization helpers for decoded JSON (objects decoded as associative
 * arrays).
 *
 * The API is served by a PHP backend: a list may be serialized as a JSON
 * array or as an object with numeric keys, and an empty map as `[]`. The spec
 * documents this as `oneOf: [array, object]` on almost every collection.
 * These helpers give every collection one stable shape.
 *
 * @internal
 */
final class Json
{
    private function __construct() {}

    /**
     * The value if it is an array (a JSON object or array), otherwise `[]`.
     *
     * @return array<array-key, mixed>
     */
    public static function obj(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    /**
     * Array or object map → list. Anything else → `[]`.
     *
     * @return list<mixed>
     */
    public static function toList(mixed $value): array
    {
        return \is_array($value) ? array_values($value) : [];
    }

    /**
     * Like toList(), but each item becomes an array (non-arrays become `[]`).
     *
     * @return list<array<array-key, mixed>>
     */
    public static function toObjectList(mixed $value): array
    {
        return array_map(self::obj(...), self::toList($value));
    }

    /**
     * Object map or list → map keyed by `name`. A JSON object (an associative
     * array) is kept as it is; the items of a JSON array are keyed by their
     * `name`; an empty array (PHP's empty map) stays empty.
     *
     * @return array<array-key, mixed>
     */
    public static function toRecordByName(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }
        if ($value === [] || !array_is_list($value)) {
            return $value;
        }
        $record = [];
        foreach ($value as $item) {
            if (\is_array($item) && isset($item['name']) && \is_string($item['name'])) {
                $record[$item['name']] = $item;
            }
        }

        return $record;
    }

    /**
     * Station coordinates may arrive as strings: converts `lat` and `lon` to
     * numbers where possible and keeps every other key.
     *
     * @param array<array-key, mixed> $station
     *
     * @return array<array-key, mixed>
     */
    public static function stationCoordinates(array $station): array
    {
        foreach (['lat', 'lon'] as $key) {
            if (\array_key_exists($key, $station)) {
                $station[$key] = self::toNumberOrNull($station[$key]) ?? $station[$key];
            }
        }

        return $station;
    }

    /**
     * Numbers and numeric strings → int|float; anything else → null.
     */
    public static function toNumberOrNull(mixed $value): int|float|null
    {
        if (\is_int($value)) {
            return $value;
        }
        if (\is_float($value)) {
            return is_finite($value) ? $value : null;
        }
        if (\is_string($value) && trim($value) !== '' && is_numeric(trim($value))) {
            $number = trim($value) + 0;

            return \is_float($number) && !is_finite($number) ? null : $number;
        }

        return null;
    }

    /**
     * Ensures the API answered with a JSON object.
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidResponseException
     */
    public static function expectObject(mixed $value, string $what): array
    {
        if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidResponseException(\sprintf('Unexpected %s response: expected a JSON object', $what));
        }

        return $value;
    }

    /**
     * Ensures the API answered with a JSON array or object map.
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidResponseException
     */
    public static function expectCollection(mixed $value, string $what): array
    {
        if (!\is_array($value)) {
            throw new InvalidResponseException(\sprintf('Unexpected %s response: expected a JSON array', $what));
        }

        return $value;
    }
}
