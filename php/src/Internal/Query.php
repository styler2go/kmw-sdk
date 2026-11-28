<?php

declare(strict_types=1);

namespace Kmw\Sdk\Internal;

use Kmw\Sdk\Exception\InvalidArgumentException;

/**
 * Query string encoding. Nested arrays use PHP-style brackets, e.g.
 * `['threshold' => ['temp' => 0.1]]` → `threshold%5Btemp%5D=0.1` and
 * `['year' => [2025, 2026]]` → `year%5B0%5D=2025&year%5B1%5D=2026`.
 * Null values are skipped. Keys and values are encoded with RFC 3986.
 *
 * @internal
 */
final class Query
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $query
     */
    public static function build(array $query): string
    {
        $pairs = [];
        foreach ($query as $key => $value) {
            self::append($pairs, $key, $value);
        }

        return $pairs === [] ? '' : '?' . implode('&', $pairs);
    }

    /**
     * @param list<string> $pairs
     */
    private static function append(array &$pairs, string $key, mixed $value): void
    {
        if ($value === null) {
            return;
        }
        if (\is_array($value)) {
            foreach ($value as $k => $v) {
                self::append($pairs, $key . '[' . $k . ']', $v);
            }

            return;
        }
        $text = match (true) {
            \is_bool($value) => $value ? 'true' : 'false',
            \is_int($value), \is_float($value) => Args::number($value),
            \is_string($value) => $value,
            $value instanceof \Stringable => (string) $value,
            default => throw new InvalidArgumentException(\sprintf('Unsupported query value for %s: %s', $key, get_debug_type($value))),
        };
        $pairs[] = rawurlencode($key) . '=' . rawurlencode($text);
    }
}
