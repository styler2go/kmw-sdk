"""Location-bound clients: ``client.location(...)`` binds the location argument once.

The methods delegate to the client's methods with the stored location, so they
send exactly the same requests. Sync and async are separate classes because their
return types differ (``T`` vs. a coroutine of ``T``); the bodies are one-liners.
"""

from __future__ import annotations

from typing import TYPE_CHECKING, Any, Literal, overload

if TYPE_CHECKING:
    from ._async_resources import AsyncForecast, AsyncStations, AsyncTools
    from ._client import AsyncKachelmann, Kachelmann
    from ._resources import Forecast, Stations, Tools
    from .types import (
        AdvancedForecast,
        Astronomy,
        Coordinates,
        CurrentWeather,
        ForecastModel,
        ForecastTimeSteps,
        StandardForecast,
        StationInformation,
        ThreeDayForecast,
        Trend14Days,
        UnitSystem,
    )

__all__ = ["AsyncLocationClient", "LocationClient"]

LatLon = tuple[float, float]


class LocationForecast:
    """``client.forecast`` with the location already set."""

    def __init__(self, forecast: Forecast, at: LatLon) -> None:
        self._forecast = forecast
        self._at = at

    @overload
    def standard(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> StandardForecast: ...
    @overload
    def standard(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    def standard(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """See ``client.forecast.standard()``."""
        return self._forecast.standard(self._at, time_steps, units=units, raw=raw, timeout=timeout)

    @overload
    def advanced(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> AdvancedForecast: ...
    @overload
    def advanced(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    def advanced(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """See ``client.forecast.advanced()``."""
        return self._forecast.advanced(self._at, time_steps, units=units, raw=raw, timeout=timeout)

    @overload
    def three_day(
        self,
        *,
        min_days: int | None = None,
        model: ForecastModel | None = None,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> ThreeDayForecast: ...
    @overload
    def three_day(
        self,
        *,
        min_days: int | None = None,
        model: ForecastModel | None = None,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    def three_day(
        self,
        *,
        min_days: int | None = None,
        model: ForecastModel | None = None,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """See ``client.forecast.three_day()``."""
        return self._forecast.three_day(
            self._at, min_days=min_days, model=model, units=units, raw=raw, timeout=timeout
        )

    @overload
    def trend_14_days(
        self,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> Trend14Days: ...
    @overload
    def trend_14_days(
        self, *, units: UnitSystem | None = None, raw: bool, timeout: float | None = None
    ) -> Any: ...
    def trend_14_days(
        self, *, units: UnitSystem | None = None, raw: bool = False, timeout: float | None = None
    ) -> Any:
        """See ``client.forecast.trend_14_days()``."""
        return self._forecast.trend_14_days(self._at, units=units, raw=raw, timeout=timeout)


class LocationStations:
    """``client.stations`` with the location already set."""

    def __init__(self, stations: Stations, at: LatLon) -> None:
        self._stations = stations
        self._at = at

    @overload
    def search(
        self,
        *,
        radius: float | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> list[StationInformation]: ...
    @overload
    def search(
        self, *, radius: float | None = None, raw: bool, timeout: float | None = None
    ) -> Any: ...
    def search(
        self, *, radius: float | None = None, raw: bool = False, timeout: float | None = None
    ) -> Any:
        """See ``client.stations.search()``."""
        return self._stations.search(self._at, radius=radius, raw=raw, timeout=timeout)


class LocationTools:
    """``client.tools`` with the location already set."""

    def __init__(self, tools: Tools, at: LatLon) -> None:
        self._tools = tools
        self._at = at

    @overload
    def astronomy(
        self, *, raw: Literal[False] = False, timeout: float | None = None
    ) -> Astronomy: ...
    @overload
    def astronomy(self, *, raw: bool, timeout: float | None = None) -> Any: ...
    def astronomy(self, *, raw: bool = False, timeout: float | None = None) -> Any:
        """See ``client.tools.astronomy()``."""
        return self._tools.astronomy(self._at, raw=raw, timeout=timeout)


class LocationClient:
    """Every location-based endpoint for one fixed location.

    Created by :meth:`kmw.Kachelmann.location`; the methods mirror the client's
    methods without the location argument and send the same requests::

        berlin = client.location({"lat": 52.52, "lon": 13.41})
        current = berlin.current()
        forecast = berlin.forecast.three_day()
    """

    def __init__(self, client: Kachelmann, at: LatLon) -> None:
        self._client = client
        self._at = at
        self.forecast = LocationForecast(client.forecast, at)
        self.stations = LocationStations(client.stations, at)
        self.tools = LocationTools(client.tools, at)

    @property
    def coordinates(self) -> Coordinates:
        """The validated location, with the longitude as ``lon``."""
        return {"lat": self._at[0], "lon": self._at[1]}

    def __repr__(self) -> str:
        return f"LocationClient(lat={self._at[0]!r}, lon={self._at[1]!r})"

    @overload
    def current(
        self,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> CurrentWeather: ...
    @overload
    def current(
        self, *, units: UnitSystem | None = None, raw: bool, timeout: float | None = None
    ) -> Any: ...
    def current(
        self, *, units: UnitSystem | None = None, raw: bool = False, timeout: float | None = None
    ) -> Any:
        """See :meth:`kmw.Kachelmann.current`."""
        return self._client.current(self._at, units=units, raw=raw, timeout=timeout)


# -- async ----------------------------------------------------------------------------


class AsyncLocationForecast:
    """``client.forecast`` of :class:`kmw.AsyncKachelmann` with the location already set."""

    def __init__(self, forecast: AsyncForecast, at: LatLon) -> None:
        self._forecast = forecast
        self._at = at

    @overload
    async def standard(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> StandardForecast: ...
    @overload
    async def standard(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    async def standard(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """See ``client.forecast.standard()``."""
        return await self._forecast.standard(
            self._at, time_steps, units=units, raw=raw, timeout=timeout
        )

    @overload
    async def advanced(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> AdvancedForecast: ...
    @overload
    async def advanced(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    async def advanced(
        self,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """See ``client.forecast.advanced()``."""
        return await self._forecast.advanced(
            self._at, time_steps, units=units, raw=raw, timeout=timeout
        )

    @overload
    async def three_day(
        self,
        *,
        min_days: int | None = None,
        model: ForecastModel | None = None,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> ThreeDayForecast: ...
    @overload
    async def three_day(
        self,
        *,
        min_days: int | None = None,
        model: ForecastModel | None = None,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    async def three_day(
        self,
        *,
        min_days: int | None = None,
        model: ForecastModel | None = None,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """See ``client.forecast.three_day()``."""
        return await self._forecast.three_day(
            self._at, min_days=min_days, model=model, units=units, raw=raw, timeout=timeout
        )

    @overload
    async def trend_14_days(
        self,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> Trend14Days: ...
    @overload
    async def trend_14_days(
        self, *, units: UnitSystem | None = None, raw: bool, timeout: float | None = None
    ) -> Any: ...
    async def trend_14_days(
        self, *, units: UnitSystem | None = None, raw: bool = False, timeout: float | None = None
    ) -> Any:
        """See ``client.forecast.trend_14_days()``."""
        return await self._forecast.trend_14_days(self._at, units=units, raw=raw, timeout=timeout)


class AsyncLocationStations:
    """``client.stations`` of :class:`kmw.AsyncKachelmann` with the location already set."""

    def __init__(self, stations: AsyncStations, at: LatLon) -> None:
        self._stations = stations
        self._at = at

    @overload
    async def search(
        self,
        *,
        radius: float | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> list[StationInformation]: ...
    @overload
    async def search(
        self, *, radius: float | None = None, raw: bool, timeout: float | None = None
    ) -> Any: ...
    async def search(
        self, *, radius: float | None = None, raw: bool = False, timeout: float | None = None
    ) -> Any:
        """See ``client.stations.search()``."""
        return await self._stations.search(self._at, radius=radius, raw=raw, timeout=timeout)


class AsyncLocationTools:
    """``client.tools`` of :class:`kmw.AsyncKachelmann` with the location already set."""

    def __init__(self, tools: AsyncTools, at: LatLon) -> None:
        self._tools = tools
        self._at = at

    @overload
    async def astronomy(
        self, *, raw: Literal[False] = False, timeout: float | None = None
    ) -> Astronomy: ...
    @overload
    async def astronomy(self, *, raw: bool, timeout: float | None = None) -> Any: ...
    async def astronomy(self, *, raw: bool = False, timeout: float | None = None) -> Any:
        """See ``client.tools.astronomy()``."""
        return await self._tools.astronomy(self._at, raw=raw, timeout=timeout)


class AsyncLocationClient:
    """Async version of :class:`LocationClient`, created by :meth:`kmw.AsyncKachelmann.location`."""

    def __init__(self, client: AsyncKachelmann, at: LatLon) -> None:
        self._client = client
        self._at = at
        self.forecast = AsyncLocationForecast(client.forecast, at)
        self.stations = AsyncLocationStations(client.stations, at)
        self.tools = AsyncLocationTools(client.tools, at)

    @property
    def coordinates(self) -> Coordinates:
        """The validated location, with the longitude as ``lon``."""
        return {"lat": self._at[0], "lon": self._at[1]}

    def __repr__(self) -> str:
        return f"AsyncLocationClient(lat={self._at[0]!r}, lon={self._at[1]!r})"

    @overload
    async def current(
        self,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> CurrentWeather: ...
    @overload
    async def current(
        self, *, units: UnitSystem | None = None, raw: bool, timeout: float | None = None
    ) -> Any: ...
    async def current(
        self, *, units: UnitSystem | None = None, raw: bool = False, timeout: float | None = None
    ) -> Any:
        """See :meth:`kmw.AsyncKachelmann.current`."""
        return await self._client.current(self._at, units=units, raw=raw, timeout=timeout)
