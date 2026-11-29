"""Typed client for the Kachelmannwetter weather API v02.

>>> from kmw import Kachelmann
>>> client = Kachelmann(api_key="...")  # or set KACHELMANN_API_KEY
>>> forecast = client.forecast.three_day({"lat": 52.52, "lon": 13.41})  # doctest: +SKIP

:class:`Kachelmann` uses the standard library only. :class:`AsyncKachelmann`
needs httpx: ``pip install 'kmw-sdk[async]'``.
"""

from __future__ import annotations

from typing import TYPE_CHECKING, Any

from . import types, units
from ._auth import Auth, BasicAuth, BearerAuth
from ._client import ENV_API_KEY, STATION_SEARCH_MAX_RADIUS_KM, AsyncKachelmann, Kachelmann
from ._core import DEFAULT_BASE_URL, DEFAULT_TIMEOUT, RetryOptions
from ._http import AsyncTransport, HttpRequest, HttpResponse, Transport, UrllibTransport
from ._location import AsyncLocationClient, LocationClient
from ._rate_limit import RateLimitInfo
from ._version import __version__
from .errors import (
    PERMISSION_DENIED_HINT,
    APIConnectionError,
    APIError,
    APITimeoutError,
    AuthenticationError,
    BadRequestError,
    InvalidArgumentError,
    InvalidResponseError,
    KachelmannError,
    MissingAPIKeyError,
    NotFoundError,
    PermissionDeniedError,
    RateLimitError,
    ServerError,
)

if TYPE_CHECKING:
    from ._httpx import HttpxTransport

__all__ = [
    "DEFAULT_BASE_URL",
    "DEFAULT_TIMEOUT",
    "ENV_API_KEY",
    "PERMISSION_DENIED_HINT",
    "STATION_SEARCH_MAX_RADIUS_KM",
    "APIConnectionError",
    "APIError",
    "APITimeoutError",
    "AsyncKachelmann",
    "AsyncLocationClient",
    "AsyncTransport",
    "Auth",
    "AuthenticationError",
    "BadRequestError",
    "BasicAuth",
    "BearerAuth",
    "HttpRequest",
    "HttpResponse",
    "HttpxTransport",
    "InvalidArgumentError",
    "InvalidResponseError",
    "Kachelmann",
    "KachelmannError",
    "LocationClient",
    "MissingAPIKeyError",
    "NotFoundError",
    "PermissionDeniedError",
    "RateLimitError",
    "RateLimitInfo",
    "RetryOptions",
    "ServerError",
    "Transport",
    "UrllibTransport",
    "__version__",
    "types",
    "units",
]


def __getattr__(name: str) -> Any:
    # HttpxTransport imports httpx, which is optional: load it on first access.
    if name == "HttpxTransport":
        from ._httpx import HttpxTransport

        return HttpxTransport
    raise AttributeError(f"module {__name__!r} has no attribute {name!r}")
