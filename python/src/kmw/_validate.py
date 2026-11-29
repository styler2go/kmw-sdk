"""Input validation and URL building. Every SDK of this repository builds the same URLs."""

from __future__ import annotations

import math
import re
from collections.abc import Mapping, Sequence
from decimal import Decimal
from typing import TYPE_CHECKING, Any, TypeGuard, TypeVar
from urllib.parse import quote, urlencode

from .errors import InvalidArgumentError

if TYPE_CHECKING:
    from .types import Location

T = TypeVar("T", bound=str)

QueryValue = str | int | float | bool | None | Sequence[Any] | Mapping[str, Any]
"""A query parameter value. Lists and mappings use PHP-style brackets."""


def is_number(value: object) -> TypeGuard[float]:
    """``int`` or ``float``, but not ``bool``."""
    return isinstance(value, (int, float)) and not isinstance(value, bool)


def js_number(value: float) -> str:
    """Formats a number like JavaScript's ``String(number)`` (``12.0`` -> ``"12"``)."""
    if isinstance(value, int) and abs(value) < 2**53:
        return str(value)
    number = float(value)
    if not math.isfinite(number):
        return "NaN" if math.isnan(number) else ("Infinity" if number > 0 else "-Infinity")
    if number == 0:
        return "0"
    if number.is_integer() and abs(number) < 2**53:
        return str(int(number))
    sign = "-" if number < 0 else ""
    # repr() gives the shortest round-trip digits, like JavaScript.
    parts = Decimal(repr(abs(number))).as_tuple()
    digits = "".join(str(d) for d in parts.digits).rstrip("0") or "0"
    exponent = int(parts.exponent) + len(parts.digits)  # value = 0.<digits> * 10**exponent
    k = len(digits)
    if k <= exponent <= 21:
        return sign + digits + "0" * (exponent - k)
    if 0 < exponent <= 21:
        return sign + digits[:exponent] + "." + digits[exponent:]
    if -6 < exponent <= 0:
        return sign + "0." + "0" * -exponent + digits
    e = exponent - 1
    mantissa = digits[0] + ("." + digits[1:] if k > 1 else "")
    return f"{sign}{mantissa}e{'+' if e > 0 else '-'}{abs(e)}"


def _coordinate(value: object, name: str, limit: int) -> float:
    if not is_number(value) or not math.isfinite(value) or not -limit <= value <= limit:
        raise InvalidArgumentError(
            f"{name} must be a number between -{limit} and {limit}, got {value!r}"
        )
    return value


def coordinates(location: Location) -> tuple[float, float]:
    """Validated ``(lat, lon)`` of a location.

    Raises :class:`InvalidArgumentError` if the location is invalid.
    """
    if isinstance(location, Mapping):
        lat = location.get("lat")
        lon = location.get("lon")
        lng = location.get("lng")
        if lon is not None and lng is not None and lon != lng:
            raise InvalidArgumentError(f"location has both lon ({lon!r}) and lng ({lng!r})")
        longitude = lon if lon is not None else lng
    elif isinstance(location, tuple) and len(location) == 2:
        lat, longitude = location
    else:
        raise InvalidArgumentError(
            'location must be a mapping like {"lat": 52.52, "lon": 13.41} or a (lat, lon) tuple'
        )
    return _coordinate(lat, "lat", 90), _coordinate(longitude, "lon", 180)


def coordinates_path(location: Location) -> str:
    """``/{lat}/{lon}`` for a location. Raises :class:`InvalidArgumentError` if it is invalid."""
    lat, lon = coordinates(location)
    return f"/{js_number(lat)}/{js_number(lon)}"


def segment(value: object, name: str) -> str:
    """Encodes one path segment like ``encodeURIComponent`` and rejects empty values."""
    if is_number(value):
        text = js_number(value)
    elif isinstance(value, str):
        text = value.strip()
    else:
        raise InvalidArgumentError(f"{name} must be a string, got {type(value).__name__}")
    if text == "":
        raise InvalidArgumentError(f"{name} must not be empty")
    return quote(text, safe="-_.!~*'()")


def one_of(value: object, allowed: Sequence[T], name: str) -> T:
    """Returns ``value`` if it is one of ``allowed``."""
    for item in allowed:
        if isinstance(value, str) and value == item:
            return item
    raise InvalidArgumentError(f"{name} must be one of {', '.join(allowed)}, got {value!r}")


def optional_number(value: object, name: str) -> float | None:
    if value is None:
        return None
    if not is_number(value) or not math.isfinite(value):
        raise InvalidArgumentError(f"{name} must be a finite number, got {value!r}")
    return value


def optional_int(value: object, name: str) -> int | None:
    if value is None:
        return None
    if not isinstance(value, int) or isinstance(value, bool):
        raise InvalidArgumentError(f"{name} must be an integer, got {value!r}")
    return value


def optional_str(value: object, name: str) -> str | None:
    if value is None:
        return None
    if not isinstance(value, str):
        raise InvalidArgumentError(f"{name} must be a string, got {type(value).__name__}")
    return value


def _query_text(value: str | float | bool) -> str:
    if isinstance(value, bool):
        return "true" if value else "false"
    if isinstance(value, (int, float)):
        return js_number(value)
    return value


def _append_query(pairs: list[tuple[str, str]], key: str, value: Any) -> None:
    if value is None:
        return
    if isinstance(value, Mapping):
        for k, v in value.items():
            _append_query(pairs, f"{key}[{k}]", v)
    elif isinstance(value, (list, tuple)):
        for index, item in enumerate(value):
            _append_query(pairs, f"{key}[{index}]", item)
    else:
        pairs.append((key, _query_text(value)))


def build_query(query: Mapping[str, QueryValue] | None) -> str:
    """Encodes a query. ``None`` values are skipped; ``{"a": {"b": 1}}`` becomes ``a[b]=1``."""
    if not query:
        return ""
    pairs: list[tuple[str, str]] = []
    for key, value in query.items():
        _append_query(pairs, key, value)
    return "?" + urlencode(pairs) if pairs else ""


_DATE = re.compile(r"[0-9]{4}-[0-9]{2}-[0-9]{2}")
_COUNTRY = re.compile(r"[A-Za-z]{2}")
_SYMBOL = re.compile(r"[A-Za-z0-9_-]+")


def is_date_string(value: str) -> bool:
    return _DATE.fullmatch(value) is not None


def is_country_code(value: str) -> bool:
    return _COUNTRY.fullmatch(value) is not None


def is_symbol(value: str) -> bool:
    return _SYMBOL.fullmatch(value) is not None
