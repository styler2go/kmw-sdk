"""Namespaces of the asynchronous client. They mirror :mod:`kmw._resources`; keep both in sync."""

from __future__ import annotations

from typing import TYPE_CHECKING, Any, Literal, overload

from . import _endpoints as endpoints

if TYPE_CHECKING:
    import builtins
    from collections.abc import Awaitable, Callable, Mapping, Sequence
    from datetime import date

    from ._core import Call, Core
    from .types import (
        AdvancedForecast,
        Astronomy,
        ClimateHeatmap,
        ClimateParameter,
        ClimateSearchResult,
        ClimateSeason,
        ClimateSpaghetti,
        ClimateStation,
        ClimateStationList,
        ClimateStripes,
        ClimateValueType,
        ForecastModel,
        ForecastTimeSteps,
        Location,
        ObservationTimeSteps,
        PhotoWindUnit,
        StandardForecast,
        StationAggregates,
        StationInformation,
        StationLatest,
        StationObservations,
        ThreeDayForecast,
        Trend14Days,
        UnitSystem,
        WeatherPhoto,
        WeatherSymbol,
    )

    AsyncRunner = Callable[[Call[Any], bool, "float | None"], Awaitable[Any]]


class AsyncForecast:
    """Forecasts for a location: ``client.forecast``.

    Values are in the client's ``units`` unless ``units=`` is passed. Every
    method accepts ``raw=True`` to get the API's JSON without normalization, and
    ``timeout=`` (seconds) to override the client's timeout for this call.
    """

    def __init__(self, core: Core, run: AsyncRunner) -> None:
        self._core = core
        self._run = run

    @overload
    async def standard(
        self,
        location: Location,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> StandardForecast: ...
    @overload
    async def standard(
        self,
        location: Location,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    async def standard(
        self,
        location: Location,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """Standard parameter package: temperature, wind, precipitation, clouds, snow.

        ``time_steps`` sets resolution and horizon: ``"1h"`` (24 h), ``"3h"``
        (120 h) or ``"6h"`` (240 h). ``GET /forecast/{lat}/{lon}/standard/{timeSteps}``
        """
        units_ = self._core.units_for(units)
        return await self._run(endpoints.standard(location, time_steps, units=units_), raw, timeout)

    @overload
    async def advanced(
        self,
        location: Location,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> AdvancedForecast: ...
    @overload
    async def advanced(
        self,
        location: Location,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    async def advanced(
        self,
        location: Location,
        time_steps: ForecastTimeSteps,
        *,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """Advanced parameter package: the standard parameters plus min/max
        temperatures, cloud layers, longer precipitation sums, radiation, WMO code
        and weather symbol. ``GET /forecast/{lat}/{lon}/advanced/{timeSteps}``
        """
        units_ = self._core.units_for(units)
        return await self._run(endpoints.advanced(location, time_steps, units=units_), raw, timeout)

    @overload
    async def three_day(
        self,
        location: Location,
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
        location: Location,
        *,
        min_days: int | None = None,
        model: ForecastModel | None = None,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    async def three_day(
        self,
        location: Location,
        *,
        min_days: int | None = None,
        model: ForecastModel | None = None,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """Day summaries with parts of the day (night, morning, afternoon, evening).

        ``min_days``: number of days to return at least. ``model``: forecast
        model, e.g. ``"ICON-D2"``; omit it to let the API choose.
        ``GET /forecast/{lat}/{lon}/3day``
        """
        call = endpoints.three_day(
            location, units=self._core.units_for(units), min_days=min_days, model=model
        )
        return await self._run(call, raw, timeout)

    @overload
    async def trend_14_days(
        self,
        location: Location,
        *,
        units: UnitSystem | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> Trend14Days: ...
    @overload
    async def trend_14_days(
        self,
        location: Location,
        *,
        units: UnitSystem | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    async def trend_14_days(
        self,
        location: Location,
        *,
        units: UnitSystem | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """14-day trend with ranges across models. ``GET /forecast/{lat}/{lon}/trend14days``"""
        call = endpoints.trend_14_days(location, units=self._core.units_for(units))
        return await self._run(call, raw, timeout)


class AsyncStations:
    """Weather stations and their observations: ``client.stations``.

    Observations are **always metric**, with wind speeds in **knots** and snow
    heights in **cm**, whatever ``units`` the client uses.
    """

    def __init__(self, core: Core, run: AsyncRunner) -> None:
        self._core = core
        self._run = run

    @overload
    async def search(
        self,
        location: Location,
        *,
        radius: float | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> list[StationInformation]: ...
    @overload
    async def search(
        self,
        location: Location,
        *,
        radius: float | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    async def search(
        self,
        location: Location,
        *,
        radius: float | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """Stations near a location, nearest first. ``GET /station/search/{lat}/{lon}``

        ``radius`` is in km. Keys of some plans are limited to
        :data:`kmw.STATION_SEARCH_MAX_RADIUS_KM` (25 km) and get a
        :class:`kmw.PermissionDeniedError` for larger values; the SDK does not
        enforce the limit.
        """
        return await self._run(endpoints.station_search(location, radius=radius), raw, timeout)

    @overload
    async def latest(
        self, station_id: str, *, raw: Literal[False] = False, timeout: float | None = None
    ) -> StationLatest: ...
    @overload
    async def latest(self, station_id: str, *, raw: bool, timeout: float | None = None) -> Any: ...
    async def latest(
        self, station_id: str, *, raw: bool = False, timeout: float | None = None
    ) -> Any:
        """Latest value of every parameter of a station.
        ``GET /station/{stationId}/observations/latest``"""
        return await self._run(endpoints.station_latest(station_id), raw, timeout)

    @overload
    async def observations(
        self,
        station_id: str,
        time_steps: Literal["10min"],
        *,
        threshold: Mapping[str, float] | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> StationObservations: ...
    @overload
    async def observations(
        self,
        station_id: str,
        time_steps: Literal["1h", "1d"],
        *,
        threshold: Mapping[str, float] | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> StationAggregates: ...
    @overload
    async def observations(
        self,
        station_id: str,
        time_steps: ObservationTimeSteps,
        *,
        threshold: Mapping[str, float] | None = None,
        raw: Literal[False] = False,
        timeout: float | None = None,
    ) -> StationObservations | StationAggregates: ...
    @overload
    async def observations(
        self,
        station_id: str,
        time_steps: ObservationTimeSteps,
        *,
        threshold: Mapping[str, float] | None = None,
        raw: bool,
        timeout: float | None = None,
    ) -> Any: ...
    async def observations(
        self,
        station_id: str,
        time_steps: ObservationTimeSteps,
        *,
        threshold: Mapping[str, float] | None = None,
        raw: bool = False,
        timeout: float | None = None,
    ) -> Any:
        """Observations of a station. ``GET /station/{stationId}/observations/{timeSteps}``

        ``"10min"``: raw observations of the last 6 hours; ``"1h"``: hourly
        aggregates of the last 24 hours; ``"1d"``: daily aggregates of the last 7
        days. ``threshold={"temp": 0.1}`` adds a threshold analysis per entry.
        """
        call = endpoints.station_observations(station_id, time_steps, threshold=threshold)
        return await self._run(call, raw, timeout)


class AsyncTools:
    """Astronomy and weather symbols: ``client.tools``."""

    def __init__(self, core: Core, run: AsyncRunner) -> None:
        self._core = core
        self._run = run

    @overload
    async def astronomy(
        self, location: Location, *, raw: Literal[False] = False, timeout: float | None = None
    ) -> Astronomy: ...
    @overload
    async def astronomy(
        self, location: Location, *, raw: bool, timeout: float | None = None
    ) -> Any: ...
    async def astronomy(
        self, location: Location, *, raw: bool = False, timeout: float | None = None
    ) -> Any:
        """Sun and moon times for 14 days. ``GET /tools/astronomy/{lat}/{lon}``"""
        return await self._run(endpoints.astronomy(location), raw, timeout)

    async def weather_symbol(self, symbol: WeatherSymbol, *, timeout: float | None = None) -> str:
        """The SVG image of a weather symbol, as text. Sends credentials if configured
        but does not require them. ``GET /tools/weatherSymbol/{symbol}.svg``"""
        result: str = await self._run(endpoints.weather_symbol(symbol), False, timeout)
        return result

    def weather_symbol_url(self, symbol: WeatherSymbol) -> str:
        """URL of a weather symbol's SVG image, e.g. for an ``<img>`` tag. Sends no request."""
        return self._core.url(endpoints.symbol_path(symbol))


class AsyncPhotos:
    """Community weather photos: ``client.photos``. **Experimental.**

    Not part of the documented API v02: the endpoints are used by the website and
    may change without notice. Public, so no credentials are sent. Photos are
    licensed to Kachelmann GmbH and contain personal data.
    """

    def __init__(self, core: Core, run: AsyncRunner) -> None:
        self._core = core
        self._run = run

    async def counts(self, *, timeout: float | None = None) -> dict[str, int]:
        """Number of photos per day (``YYYY-MM-DD``)."""
        result: dict[str, int] = await self._run(endpoints.photo_counts(), False, timeout)
        return result

    async def list(
        self,
        start_date: str | date,
        end_date: str | date,
        *,
        wind_unit: PhotoWindUnit | None = None,
        units: UnitSystem | None = None,
        timeout: float | None = None,
    ) -> builtins.list[WeatherPhoto]:
        """Photos taken between two days (inclusive).

        Dates are ``YYYY-MM-DD`` strings, :class:`~datetime.date` or
        :class:`~datetime.datetime` objects (aware datetimes are converted to UTC).
        ``units`` sets the length unit of the attached weather data; unlike the
        forecasts it does not default to the client's units.
        """
        call = endpoints.photo_list(start_date, end_date, wind_unit=wind_unit, units=units)
        result: builtins.list[WeatherPhoto] = await self._run(call, False, timeout)
        return result

    async def get(self, photo_id: str, *, timeout: float | None = None) -> WeatherPhoto:
        """One photo with its EXIF details."""
        result: WeatherPhoto = await self._run(endpoints.photo_get(photo_id), False, timeout)
        return result


class AsyncClimate:
    """Climate data of long-term stations: ``client.experimental.climate``. **Experimental.**

    Not part of the documented API v02: these are the endpoints behind the
    website's climate charts and may change without notice. They need an API key.
    """

    def __init__(self, core: Core, run: AsyncRunner) -> None:
        self._core = core
        self._run = run

    async def stations(self, country: str, *, timeout: float | None = None) -> ClimateStationList:
        """Climate stations of a country (ISO 3166-1 alpha-2, e.g. ``"DE"``) plus large cities."""
        result: ClimateStationList = await self._run(
            endpoints.climate_stations(country), False, timeout
        )
        return result

    async def search(
        self, query: str, *, timeout: float | None = None
    ) -> list[ClimateSearchResult]:
        """Climate stations whose name, or a place near them, matches ``query``."""
        result: list[ClimateSearchResult] = await self._run(
            endpoints.climate_search(query), False, timeout
        )
        return result

    async def station(self, station_id: str, *, timeout: float | None = None) -> ClimateStation:
        """Details, supported charts and records of a climate station."""
        result: ClimateStation = await self._run(
            endpoints.climate_station(station_id), False, timeout
        )
        return result

    async def stripes(
        self,
        station_id: str,
        *,
        param: ClimateParameter,
        by: Literal["byYear", "bySeason"] | None = None,
        season: ClimateSeason | None = None,
        start: int | None = None,
        end: int | None = None,
        reference: str | None = None,
        type: ClimateValueType | None = None,
        timeout: float | None = None,
    ) -> ClimateStripes:
        """Warming stripes: one value per year (``by="byYear"``, default) or per
        season (``by="bySeason"`` with ``season=``). ``reference`` is a period like
        ``"1961-1990"``; ``type="difference"`` returns deviations from it."""
        call = endpoints.climate_stripes(
            station_id, param=param, by=by, season=season, start=start, end=end,
            reference=reference, type=type,
        )  # fmt: skip
        result: ClimateStripes = await self._run(call, False, timeout)
        return result

    async def heatmap(
        self,
        station_id: str,
        *,
        param: ClimateParameter,
        by: Literal["byYear", "byMonth"] | None = None,
        year: int | None = None,
        start: int | None = None,
        end: int | None = None,
        reference: str | None = None,
        type: ClimateValueType | None = None,
        timeout: float | None = None,
    ) -> ClimateHeatmap:
        """Monthly, seasonal and yearly values as a heatmap (``by="byYear"``, default),
        or the days of one ``year`` (``by="byMonth"``)."""
        call = endpoints.climate_heatmap(
            station_id, param=param, by=by, year=year, start=start, end=end,
            reference=reference, type=type,
        )  # fmt: skip
        result: ClimateHeatmap = await self._run(call, False, timeout)
        return result

    async def spaghetti(
        self,
        station_id: str,
        *,
        param: ClimateParameter,
        compared_years: Sequence[int] | None = None,
        start: int | None = None,
        end: int | None = None,
        reference: str | None = None,
        type: ClimateValueType | None = None,
        timeout: float | None = None,
    ) -> ClimateSpaghetti:
        """Daily course of every year plus the reference period; up to 5
        ``compared_years`` are highlighted."""
        call = endpoints.climate_spaghetti(
            station_id, param=param, compared_years=compared_years, start=start, end=end,
            reference=reference, type=type,
        )  # fmt: skip
        result: ClimateSpaghetti = await self._run(call, False, timeout)
        return result


class AsyncExperimental:
    """Endpoints outside the documented API v02: ``client.experimental``."""

    def __init__(self, core: Core, run: AsyncRunner) -> None:
        self.climate = AsyncClimate(core, run)
        """Climate data of long-term stations."""
