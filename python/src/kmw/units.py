"""Unit conversions and WMO code classification.

Forecasts report wind speeds in **m/s** (metric) or mph (imperial); station
observations always report them in **knots**. These helpers convert between the
units. ``digits`` rounds the result half up (like JavaScript's ``Math.round``),
so every SDK of this repository returns the same numbers.
"""

from __future__ import annotations

import math
from typing import Literal

__all__ = [
    "WmoCategory",
    "celsius_to_fahrenheit",
    "classify_wmo_code",
    "fahrenheit_to_celsius",
    "inch_to_mm",
    "kmh_to_mps",
    "knots_to_kmh",
    "knots_to_mph",
    "knots_to_mps",
    "mm_to_inch",
    "mph_to_kmh",
    "mps_to_kmh",
    "mps_to_knots",
]


def _round(value: float, digits: int | None) -> float:
    if digits is None:
        return value
    factor = 10.0**digits
    return math.floor(value * factor + 0.5) / factor


def knots_to_kmh(kn: float, digits: int | None = None) -> float:
    """Knots -> km/h (``kn * 1.852``)."""
    return _round(kn * 1.852, digits)


def knots_to_mps(kn: float, digits: int | None = None) -> float:
    """Knots -> m/s."""
    return _round(kn * 1852 / 3600, digits)


def knots_to_mph(kn: float, digits: int | None = None) -> float:
    """Knots -> mph."""
    return _round(kn * 1.852 / 1.609344, digits)


def mps_to_kmh(mps: float, digits: int | None = None) -> float:
    """m/s -> km/h (``mps * 3.6``). Forecast wind speeds are in m/s with ``units="metric"``."""
    return _round(mps * 3.6, digits)


def mps_to_knots(mps: float, digits: int | None = None) -> float:
    """m/s -> knots."""
    return _round(mps * 3600 / 1852, digits)


def mph_to_kmh(mph: float, digits: int | None = None) -> float:
    """mph -> km/h."""
    return _round(mph * 1.609344, digits)


def kmh_to_mps(kmh: float, digits: int | None = None) -> float:
    """km/h -> m/s."""
    return _round(kmh / 3.6, digits)


def celsius_to_fahrenheit(celsius: float, digits: int | None = None) -> float:
    """°C -> °F."""
    return _round(celsius * 9 / 5 + 32, digits)


def fahrenheit_to_celsius(fahrenheit: float, digits: int | None = None) -> float:
    """°F -> °C."""
    return _round((fahrenheit - 32) * 5 / 9, digits)


def mm_to_inch(mm: float, digits: int | None = None) -> float:
    """Millimetres -> inches."""
    return _round(mm / 25.4, digits)


def inch_to_mm(inch: float, digits: int | None = None) -> float:
    """Inches -> millimetres."""
    return _round(inch * 25.4, digits)


WmoCategory = Literal[
    "none",
    "haze",
    "mist",
    "nearby",
    "recent",
    "duststorm",
    "blowingSnow",
    "fog",
    "drizzle",
    "rain",
    "snow",
    "showers",
    "thunderstorm",
]
"""Groups of the WMO present weather codes (table 4677)."""


def classify_wmo_code(code: float) -> WmoCategory | None:
    """Groups a WMO present weather code (``wmoCode``, 0-99), or ``None`` for other values.

    ``none`` 0-3 (no significant weather), ``haze`` 4-9, ``mist`` 10-12, ``nearby``
    13-19 (in sight, not at the station), ``recent`` 20-29 (during the preceding
    hour), ``duststorm`` 30-35, ``blowingSnow`` 36-39, ``fog`` 40-49, ``drizzle``
    50-59, ``rain`` 60-69, ``snow`` 70-79, ``showers`` 80-90, ``thunderstorm`` 91-99.
    """
    if isinstance(code, bool) or not isinstance(code, (int, float)):
        return None
    if not float(code).is_integer() or not 0 <= code <= 99:
        return None
    for upper, category in _WMO_GROUPS:
        if code <= upper:
            return category
    return "thunderstorm"


_WMO_GROUPS: tuple[tuple[int, WmoCategory], ...] = (
    (3, "none"),
    (9, "haze"),
    (12, "mist"),
    (19, "nearby"),
    (29, "recent"),
    (35, "duststorm"),
    (39, "blowingSnow"),
    (49, "fog"),
    (59, "drizzle"),
    (69, "rain"),
    (79, "snow"),
    (90, "showers"),
)
