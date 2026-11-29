"""Response normalization.

The API is served by a PHP backend: a list may be serialized as a JSON array or
as an object with numeric keys, and an empty map as ``[]``. The spec documents
this as ``oneOf: [array, object]`` on almost every collection. These helpers
give every collection one stable shape.
"""

from __future__ import annotations

import math
import re
from typing import Any

from .errors import InvalidResponseError

_ARRAY_INDEX = re.compile(r"0|[1-9][0-9]*")
_DECIMAL = re.compile(r"[+-]?(?:[0-9]+\.?[0-9]*|\.[0-9]+)(?:[eE][+-]?[0-9]+)?")
_INTEGER = re.compile(r"[+-]?[0-9]+")
_RADIX = re.compile(r"0(?:[xX][0-9a-fA-F]+|[oO][0-7]+|[bB][01]+)")


def _is_array_index(key: str) -> bool:
    return _ARRAY_INDEX.fullmatch(key) is not None and int(key) < 2**32 - 1


def to_array(value: Any) -> list[Any]:
    """List or object map -> list, in JavaScript's ``Object.values`` order; else ``[]``."""
    if isinstance(value, list):
        return value
    if isinstance(value, dict):
        # JavaScript lists integer-like keys first, in ascending order.
        indices = sorted((k for k in value if _is_array_index(k)), key=int)
        others = [k for k in value if not _is_array_index(k)]
        return [value[k] for k in [*indices, *others]]
    return []


def to_record_by_name(value: Any) -> dict[str, Any]:
    """Object map or list -> map keyed by ``name``. ``[]`` (PHP's empty map) becomes ``{}``."""
    if isinstance(value, dict):
        return value
    record: dict[str, Any] = {}
    if isinstance(value, list):
        for item in value:
            if isinstance(item, dict) and isinstance(item.get("name"), str):
                record[item["name"]] = item
    return record


def _parse_number(text: str) -> float | None:
    """JavaScript ``Number(text)`` for a trimmed, non-empty string; ``None`` if not finite."""
    if _INTEGER.fullmatch(text):
        return int(text)
    if _DECIMAL.fullmatch(text):
        number = float(text)
        return number if math.isfinite(number) else None
    if _RADIX.fullmatch(text):
        return int(text, 0)
    return None


def to_number_or_null(value: Any) -> float | None:
    """Numbers and numeric strings -> number; anything else -> ``None``."""
    if isinstance(value, bool):
        return None
    if isinstance(value, (int, float)):
        return value if math.isfinite(value) else None
    if isinstance(value, str) and value.strip() != "":
        return _parse_number(value.strip())
    return None


def expect_object(value: Any, what: str) -> dict[str, Any]:
    """Ensures the API answered with a JSON object."""
    if not isinstance(value, dict):
        raise InvalidResponseError(f"Unexpected {what} response: expected a JSON object")
    return value


def expect_collection(value: Any, what: str) -> list[Any] | dict[str, Any]:
    """Ensures the API answered with a JSON array or object map."""
    if not isinstance(value, (list, dict)):
        raise InvalidResponseError(f"Unexpected {what} response: expected a JSON array")
    return value
