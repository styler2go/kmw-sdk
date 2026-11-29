from __future__ import annotations

import math
from dataclasses import dataclass
from datetime import datetime, timedelta, timezone
from email.utils import parsedate_to_datetime
from typing import TYPE_CHECKING

if TYPE_CHECKING:
    from collections.abc import Mapping


@dataclass(frozen=True)
class RateLimitInfo:
    """Rate-limit state as reported by the API in its response headers.

    The Hobby plan allows 120 requests per minute and 700 requests per day;
    Business Starter allows 250 requests per minute.
    """

    limit: int | None = None
    """Value of ``x-ratelimit-limit``: the request quota of the current window."""
    remaining: int | None = None
    """Value of ``x-ratelimit-remaining``: requests left in the current window."""
    retry_after: datetime | None = None
    """Value of ``x-ratelimit-retry-after`` (timezone-aware): when requests are
    allowed again after hitting the limit."""


def _number(value: str | None) -> float | None:
    if value is None or value.strip() == "":
        return None
    try:
        number = float(value.strip())
    except ValueError:
        return None
    return number if math.isfinite(number) else None


def _int(value: str | None) -> int | None:
    number = _number(value)
    return int(number) if number is not None and number.is_integer() else None


def _datetime(value: str | None) -> datetime | None:
    if value is None or value.strip() == "":
        return None
    text = value.strip()
    # The API sends an ISO 8601 timestamp; tolerate a number of seconds and HTTP dates too.
    seconds = _number(text)
    if seconds is not None:
        try:
            return datetime.now(timezone.utc) + timedelta(seconds=seconds)
        except OverflowError:
            return None
    try:
        # Python 3.10 does not accept a trailing "Z".
        parsed = datetime.fromisoformat(text[:-1] + "+00:00" if text[-1] in "Zz" else text)
    except ValueError:
        try:
            parsed = parsedate_to_datetime(text)
        except (TypeError, ValueError, IndexError):
            return None
    return parsed if parsed.tzinfo is not None else parsed.replace(tzinfo=timezone.utc)


def parse_rate_limit(headers: Mapping[str, str]) -> RateLimitInfo | None:
    """Reads the ``x-ratelimit-*`` headers (lower-case names). ``None`` if none is present."""
    limit = _int(headers.get("x-ratelimit-limit"))
    remaining = _int(headers.get("x-ratelimit-remaining"))
    retry_after = _datetime(headers.get("x-ratelimit-retry-after"))
    if limit is None and remaining is None and retry_after is None:
        return None
    return RateLimitInfo(limit=limit, remaining=remaining, retry_after=retry_after)
