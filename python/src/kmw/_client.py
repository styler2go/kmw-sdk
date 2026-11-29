"""The clients: :class:`Kachelmann` (sync, stdlib) and :class:`AsyncKachelmann` (httpx)."""

from __future__ import annotations

import os
from typing import TYPE_CHECKING, Any, Literal, overload

from . import _endpoints as endpoints
from ._async_resources import (
    AsyncExperimental,
    AsyncForecast,
    AsyncPhotos,
    AsyncStations,
    AsyncTools,
)
from ._auth import resolve_credentials
from ._core import (
    DEFAULT_BASE_URL,
    DEFAULT_TIMEOUT,
    Call,
    Core,
    RetryOptions,
    resolve_base_url,
    resolve_headers,
    resolve_retry,
    resolve_timeout,
    resolve_units,
)
from ._http import UrllibTransport
from ._location import AsyncLocationClient, LocationClient
from ._resources import Experimental, Forecast, Photos, Stations, Tools
from ._validate import coordinates

if TYPE_CHECKING:
    from collections.abc import Mapping
    from types import TracebackType

    from ._auth import Auth
    from ._http import AsyncTransport, Transport
    from ._rate_limit import RateLimitInfo
    from .types import CurrentWeather, Location, UnitSystem

__all__ = ["ENV_API_KEY", "STATION_SEARCH_MAX_RADIUS_KM", "AsyncKachelmann", "Kachelmann"]

STATION_SEARCH_MAX_RADIUS_KM = 25
"""Largest station search radius in km that keys of some plans (e.g. Hobby,
Smart-Home) accept; larger radii fail with :class:`~kmw.PermissionDeniedError`.
Documented, not enforced: other plans may allow more."""

ENV_API_KEY = "KACHELMANN_API_KEY"
"""Environment variable read when no ``api_key`` (and no ``auth``) is passed."""


def _core(
    *,
    api_key: str | None,
    auth: Auth | None,
    units: object,
    base_url: object,
    timeout: object,
    retry: object,
    headers: object,
) -> Core:
    env_key = None if auth is not None else os.environ.get(ENV_API_KEY)
    return Core(
        credentials=resolve_credentials(api_key, auth, env_key),
        base_url=resolve_base_url(base_url),
        timeout=resolve_timeout(timeout),
        retry=resolve_retry(retry),
        headers=resolve_headers(headers),
        units=resolve_units(units),
    )


class Kachelmann:
    """Synchronous client of the Kachelmannwetter API v02. Uses the standard library only.

    Args:
        api_key: Your API key. Defaults to the ``KACHELMANN_API_KEY`` environment variable.
        auth: Enterprise credentials (:class:`~kmw.BasicAuth` / :class:`~kmw.BearerAuth`)
            instead of an API key.
        units: Default system of units for forecasts and current weather.
        base_url: API base URL.
        timeout: Timeout per attempt, in seconds; ``0`` disables it.
        retry: Number of retries for connection errors, timeouts, 429 and 5xx, or
            :class:`~kmw.RetryOptions`. Disabled by default: plans have a daily limit.
        headers: Extra request headers. ``X-API-Key``, ``Authorization`` and
            ``Accept`` are set by the SDK and ignored here.
        transport: Sends the requests; defaults to :class:`~kmw.UrllibTransport`.

    Example::

        from kmw import Kachelmann

        client = Kachelmann(api_key="...")
        forecast = client.forecast.three_day({"lat": 52.52, "lon": 13.41})
    """

    def __init__(
        self,
        *,
        api_key: str | None = None,
        auth: Auth | None = None,
        units: UnitSystem = "metric",
        base_url: str = DEFAULT_BASE_URL,
        timeout: float = DEFAULT_TIMEOUT,
        retry: int | RetryOptions = 0,
        headers: Mapping[str, str] | None = None,
        transport: Transport | None = None,
    ) -> None:
        self._core = _core(
            api_key=api_key, auth=auth, units=units, base_url=base_url, timeout=timeout,
            retry=retry, headers=headers,
        )  # fmt: skip
        self._transport: Transport = transport if transport is not None else UrllibTransport()
        self.forecast = Forecast(self._core, self._run)
        """Forecasts: standard, advanced, three_day, trend_14_days."""
        self.stations = Stations(self._core, self._run)
        """Weather stations: search, latest, observations."""
        self.tools = Tools(self._core, self._run)
        """Astronomy and weather symbols."""
        self.photos = Photos(self._core, self._run)
        """Community weather photos. **Experimental.**"""
        self.experimental = Experimental(self._core, self._run)
        """Endpoints outside the documented API: ``climate``."""

    def _run(self, call: Call[Any], raw: bool, timeout: float | None) -> Any:
        body = self._core.send(self._transport, call.request, self._core.call_timeout(timeout))
        return body if raw else call.parse(body)

    @property
    def units(self) -> UnitSystem:
        """Default system of units."""
        return self._core.units

    @property
    def rate_limit(self) -> RateLimitInfo | None:
        """Rate limit headers of the latest response that had them, or ``None``."""
        return self._core.rate_limit

    @overload
    def current(
        self,
        location: Location,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> CurrentWeather: ...
    @overload
    def current(
        self,
        location: Location,
        *,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    def current(
        self,
        location: Location,
        *,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """Current weather, combined from nearby stations, analyses and forecasts.
        ``GET /current/{lat}/{lon}``"""
        call = endpoints.current(location, units=self._core.units_for(units))
        return self._run(call, raw, timeout)

    def location(self, location: Location) -> LocationClient:
        """Binds a location: returns a client whose location-based methods need no
        location argument. Raises :class:`~kmw.InvalidArgumentError` right away if
        the location is invalid::

            berlin = client.location({"lat": 52.52, "lon": 13.41})
            berlin.current()
            berlin.forecast.standard("1h")
        """
        return LocationClient(self, coordinates(location))

    def close(self) -> None:
        """Releases the transport, if it has a ``close()`` method."""
        close = getattr(self._transport, "close", None)
        if callable(close):
            close()

    def __enter__(self) -> Kachelmann:
        return self

    def __exit__(
        self,
        exc_type: type[BaseException] | None,
        exc: BaseException | None,
        traceback: TracebackType | None,
    ) -> None:
        self.close()

    def __repr__(self) -> str:
        return f"Kachelmann(base_url={self._core.base_url!r}, units={self._core.units!r})"


class AsyncKachelmann:
    """Asynchronous client of the Kachelmannwetter API v02.

    Same options and methods as :class:`Kachelmann`, but the methods are
    coroutines. The default transport needs httpx: ``pip install 'kmw-sdk[async]'``.
    Close the client with ``await client.aclose()`` or use ``async with``.

    Example::

        async with AsyncKachelmann(api_key="...") as client:
            forecast = await client.forecast.three_day({"lat": 52.52, "lon": 13.41})
    """

    def __init__(
        self,
        *,
        api_key: str | None = None,
        auth: Auth | None = None,
        units: UnitSystem = "metric",
        base_url: str = DEFAULT_BASE_URL,
        timeout: float = DEFAULT_TIMEOUT,
        retry: int | RetryOptions = 0,
        headers: Mapping[str, str] | None = None,
        transport: AsyncTransport | None = None,
    ) -> None:
        self._core = _core(
            api_key=api_key, auth=auth, units=units, base_url=base_url, timeout=timeout,
            retry=retry, headers=headers,
        )  # fmt: skip
        self._transport: AsyncTransport = (
            transport if transport is not None else _default_async_transport()
        )
        self.forecast = AsyncForecast(self._core, self._run)
        """Forecasts: standard, advanced, three_day, trend_14_days."""
        self.stations = AsyncStations(self._core, self._run)
        """Weather stations: search, latest, observations."""
        self.tools = AsyncTools(self._core, self._run)
        """Astronomy and weather symbols."""
        self.photos = AsyncPhotos(self._core, self._run)
        """Community weather photos. **Experimental.**"""
        self.experimental = AsyncExperimental(self._core, self._run)
        """Endpoints outside the documented API: ``climate``."""

    async def _run(self, call: Call[Any], raw: bool, timeout: float | None) -> Any:
        request_timeout = self._core.call_timeout(timeout)
        body = await self._core.send_async(self._transport, call.request, request_timeout)
        return body if raw else call.parse(body)

    @property
    def units(self) -> UnitSystem:
        """Default system of units."""
        return self._core.units

    @property
    def rate_limit(self) -> RateLimitInfo | None:
        """Rate limit headers of the latest response that had them, or ``None``."""
        return self._core.rate_limit

    @overload
    async def current(
        self,
        location: Location,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> CurrentWeather: ...
    @overload
    async def current(
        self,
        location: Location,
        *,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    async def current(
        self,
        location: Location,
        *,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """Current weather. See :meth:`Kachelmann.current`."""
        call = endpoints.current(location, units=self._core.units_for(units))
        return await self._run(call, raw, timeout)

    def location(self, location: Location) -> AsyncLocationClient:
        """Binds a location. See :meth:`Kachelmann.location`."""
        return AsyncLocationClient(self, coordinates(location))

    async def aclose(self) -> None:
        """Releases the transport, if it has an ``aclose()`` method."""
        aclose = getattr(self._transport, "aclose", None)
        if callable(aclose):
            await aclose()

    async def __aenter__(self) -> AsyncKachelmann:
        return self

    async def __aexit__(
        self,
        exc_type: type[BaseException] | None,
        exc: BaseException | None,
        traceback: TracebackType | None,
    ) -> None:
        await self.aclose()

    def __repr__(self) -> str:
        return f"AsyncKachelmann(base_url={self._core.base_url!r}, units={self._core.units!r})"


def _default_async_transport() -> AsyncTransport:
    try:
        from ._httpx import HttpxTransport
    except ImportError as error:
        raise ImportError(
            "AsyncKachelmann needs httpx for its default transport: "
            "pip install 'kmw-sdk[async]' (or pass transport=...)"
        ) from error
    return HttpxTransport()
