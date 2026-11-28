<?php

declare(strict_types=1);

namespace Kmw\Sdk;

/**
 * Small unit conversion helpers. Forecasts use **m/s** for wind (metric),
 * station observations use **knots**, and most people expect km/h.
 *
 * Every conversion takes an optional number of decimal digits to round to
 * (half up, like JavaScript's `Math.round`).
 *
 * ```php
 * Units::knotsToKmh(10);      // 18.52
 * Units::mpsToKmh(4.2, 1);    // 15.1
 * ```
 */
final class Units
{
    private function __construct()
    {
    }

    /** Knots → km/h. */
    public static function knotsToKmh(int|float $kn, ?int $digits = null): float
    {
        return self::round($kn * 1.852, $digits);
    }

    /** Knots → m/s. */
    public static function knotsToMps(int|float $kn, ?int $digits = null): float
    {
        return self::round($kn * 1852 / 3600, $digits);
    }

    /** Knots → mph. */
    public static function knotsToMph(int|float $kn, ?int $digits = null): float
    {
        return self::round($kn * 1.852 / 1.609344, $digits);
    }

    /** m/s → km/h. */
    public static function mpsToKmh(int|float $mps, ?int $digits = null): float
    {
        return self::round($mps * 3.6, $digits);
    }

    /** m/s → knots. */
    public static function mpsToKnots(int|float $mps, ?int $digits = null): float
    {
        return self::round($mps * 3600 / 1852, $digits);
    }

    /** mph → km/h. */
    public static function mphToKmh(int|float $mph, ?int $digits = null): float
    {
        return self::round($mph * 1.609344, $digits);
    }

    /** km/h → m/s. */
    public static function kmhToMps(int|float $kmh, ?int $digits = null): float
    {
        return self::round($kmh / 3.6, $digits);
    }

    /** °C → °F. */
    public static function celsiusToFahrenheit(int|float $c, ?int $digits = null): float
    {
        return self::round($c * 9 / 5 + 32, $digits);
    }

    /** °F → °C. */
    public static function fahrenheitToCelsius(int|float $f, ?int $digits = null): float
    {
        return self::round(($f - 32) * 5 / 9, $digits);
    }

    /** Millimetres → inches. */
    public static function mmToInch(int|float $mm, ?int $digits = null): float
    {
        return self::round($mm / 25.4, $digits);
    }

    /** Inches → millimetres. */
    public static function inchToMm(int|float $inch, ?int $digits = null): float
    {
        return self::round($inch * 25.4, $digits);
    }

    /**
     * Groups a WMO 4677 present weather code (0–99), e.g. from the `wmoCode`
     * of an advanced forecast. Returns null for anything that is not an
     * integer between 0 and 99.
     */
    public static function classifyWmoCode(int|float $code): ?WmoCategory
    {
        if (\is_float($code)) {
            if (!is_finite($code) || floor($code) !== $code) {
                return null;
            }
            $code = (int) $code;
        }

        return match (true) {
            $code < 0, $code > 99 => null,
            $code <= 3 => WmoCategory::None,
            $code <= 9 => WmoCategory::Haze,
            $code <= 12 => WmoCategory::Mist,
            $code <= 19 => WmoCategory::Nearby,
            $code <= 29 => WmoCategory::Recent,
            $code <= 35 => WmoCategory::Duststorm,
            $code <= 39 => WmoCategory::BlowingSnow,
            $code <= 49 => WmoCategory::Fog,
            $code <= 59 => WmoCategory::Drizzle,
            $code <= 69 => WmoCategory::Rain,
            $code <= 79 => WmoCategory::Snow,
            $code <= 90 => WmoCategory::Showers,
            default => WmoCategory::Thunderstorm,
        };
    }

    private static function round(int|float $value, ?int $digits): float
    {
        if ($digits === null) {
            return (float) $value;
        }
        $factor = 10 ** $digits;

        return floor($value * $factor + 0.5) / $factor;
    }
}
