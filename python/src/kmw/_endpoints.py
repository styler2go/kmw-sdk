"""One builder per endpoint: validates the arguments and returns the request plus its normalizer.

The sync and the async client share these builders; only the transport differs.
Arguments are validated when the builder runs, so invalid input raises before
anything is sent.
"""

from __future__ import annotations

from collections.abc import Mapping, Sequence
from datetime import date, datetime, timezone
from typing import TYPE_CHECKING, Any, cast

from ._core import Call, Request
from ._normalize import (
    expect_collection,
    expect_object,
    to_array,
    to_number_or_null,
    to_record_by_name,
)
from ._validate import (
    coordinates_path,
    is_country_code,
    is_date_string,
    is_number,
    is_symbol,
    one_of,
    optional_int,
    optional_number,
    optional_str,
    segment,
)
from .errors import InvalidArgumentError, InvalidResponseError

if TYPE_CHECKING:
    from .types import (
        AdvancedForecast,
        Astronomy,
        ClimateHeatmap,
        ClimateSearchResult,
        ClimateSpaghetti,
        ClimateStation,
        ClimateStationList,
        ClimateStripes,
        CurrentWeather,
        Location,
        StandardForecast,
        StationInformation,
        StationLatest,
        ThreeDayForecast,
        Trend14Days,
        UnitSystem,
        WeatherPhoto,
    )

FORECAST_TIME_STEPS = ("1h", "3h", "6h")
OBSERVATION_TIME_STEPS = ("10min", "1h", "1d")
THREE_DAY_ACCEPT = "application/vnd.kmw.v2+json"
CLIMATE_PARAMETERS = ("tlmean", "rrsum", "shsum")
MAX_COMPARED_YEARS = 5
_CLIMATE = "/_frontend"
_PHOTOS = "/community/weatherphotos"

Json = dict[str, Any]


def _units(raw: Json, units: UnitSystem) -> Any:
    value = raw.get("systemOfUnits")
    return units if value is None else value


# -- current weather ----------------------------------------------------------


def _normalize_station(raw: Json) -> Json:
    station = dict(raw)
    for key in ("lat", "lon"):
        if key in station:
            number = to_number_or_null(station[key])
            if number is not None:
                station[key] = number
    return station


def _current_value(value: Any) -> Any:
    if not isinstance(value, dict):
        return value
    entry = {**value, "value": value.get("value")}
    if isinstance(entry.get("station"), dict):
        entry["station"] = _normalize_station(entry["station"])
    return entry


def current(location: Location, *, units: UnitSystem) -> Call[CurrentWeather]:
    def parse(body: Any) -> CurrentWeather:
        raw = expect_object(body, "current weather")
        data = {name: _current_value(v) for name, v in to_record_by_name(raw.get("data")).items()}
        result = {**raw, "systemOfUnits": _units(raw, units), "data": data}
        return cast("CurrentWeather", result)

    path = f"/current{coordinates_path(location)}"
    return Call(Request(path, {"units": units}), parse)


# -- forecasts ------------------------------------------------------------------


def _with_risks(item: Any) -> Any:
    return {**item, "risks": to_array(item.get("risks"))} if isinstance(item, dict) else item


def _series(location: Location, kind: str, time_steps: object, units: UnitSystem) -> Call[Any]:
    steps = one_of(time_steps, FORECAST_TIME_STEPS, "time_steps")

    def parse(body: Any) -> Any:
        raw = expect_object(body, f"{kind} forecast")
        return {
            **raw,
            "systemOfUnits": _units(raw, units),
            "data": to_array(raw.get("data")),
        }

    path = f"/forecast{coordinates_path(location)}/{kind}/{steps}"
    return Call(Request(path, {"units": units}), parse)


def standard(
    location: Location, time_steps: object, *, units: UnitSystem
) -> Call[StandardForecast]:
    return _series(location, "standard", time_steps, units)


def advanced(
    location: Location, time_steps: object, *, units: UnitSystem
) -> Call[AdvancedForecast]:
    return _series(location, "advanced", time_steps, units)


def three_day(
    location: Location, *, units: UnitSystem, min_days: object, model: object
) -> Call[ThreeDayForecast]:
    def parse(body: Any) -> ThreeDayForecast:
        raw = expect_object(body, "3-day forecast")
        days = [
            {
                **_with_risks(day),
                "timeOfDay": [_with_risks(t) for t in to_array(day.get("timeOfDay"))],
            }
            for day in to_array(raw.get("data"))
            if isinstance(day, dict)
        ]
        result = {**raw, "systemOfUnits": _units(raw, units), "data": days}
        return cast("ThreeDayForecast", result)

    query = {
        "units": units,
        "minDays": optional_int(min_days, "min_days"),
        "model": optional_str(model, "model"),
    }
    path = f"/forecast{coordinates_path(location)}/3day"
    return Call(Request(path, query, accept=THREE_DAY_ACCEPT), parse)


def trend_14_days(location: Location, *, units: UnitSystem) -> Call[Trend14Days]:
    def parse(body: Any) -> Trend14Days:
        raw = expect_object(body, "14-day trend")
        data = [_with_risks(day) for day in to_array(raw.get("data"))]
        result = {**raw, "systemOfUnits": _units(raw, units), "data": data}
        return cast("Trend14Days", result)

    path = f"/forecast{coordinates_path(location)}/trend14days"
    return Call(Request(path, {"units": units}), parse)


# -- stations -------------------------------------------------------------------


def station_search(location: Location, *, radius: object) -> Call[list[StationInformation]]:
    def parse(body: Any) -> list[StationInformation]:
        items = to_array(expect_collection(body, "station search"))
        return [
            cast("StationInformation", _normalize_station(i)) for i in items if isinstance(i, dict)
        ]

    path = f"/station/search{coordinates_path(location)}"
    return Call(Request(path, {"radius": optional_number(radius, "radius")}), parse)


def _station_header(raw: Json) -> Json:
    return {
        **raw,
        "lat": to_number_or_null(raw.get("lat")),
        "lon": to_number_or_null(raw.get("lon")),
        "ele": to_number_or_null(raw.get("ele")),
    }


def _observation(raw: Any) -> Any:
    if not isinstance(raw, dict):
        return raw
    entry = {**raw, "thresholds": to_record_by_name(raw.get("thresholds"))}
    if "snowHeight" in raw:
        entry["snowHeight"] = to_number_or_null(raw["snowHeight"])
    return entry


def station_latest(station_id: object) -> Call[StationLatest]:
    def parse(body: Any) -> StationLatest:
        raw = expect_object(body, "latest observations")
        result = {**_station_header(raw), "data": to_record_by_name(raw.get("data"))}
        return cast("StationLatest", result)

    path = f"/station/{segment(station_id, 'station_id')}/observations/latest"
    return Call(Request(path), parse)


def station_observations(station_id: object, time_steps: object, *, threshold: object) -> Call[Any]:
    steps = one_of(time_steps, OBSERVATION_TIME_STEPS, "time_steps")
    if threshold is not None and (
        not isinstance(threshold, Mapping)
        or not all(isinstance(k, str) and is_number(v) for k, v in threshold.items())
    ):
        raise InvalidArgumentError("threshold must map parameter names to numbers")

    def parse(body: Any) -> Any:
        raw = expect_object(body, "observations")
        return {
            **_station_header(raw),
            "data": [_observation(e) for e in to_array(raw.get("data"))],
        }

    path = f"/station/{segment(station_id, 'station_id')}/observations/{steps}"
    query = {"threshold": dict(threshold) if threshold is not None else None}
    return Call(Request(path, query), parse)


# -- tools ------------------------------------------------------------------------


def astronomy(location: Location) -> Call[Astronomy]:
    def parse(body: Any) -> Astronomy:
        raw = expect_object(body, "astronomy")
        return cast("Astronomy", {**raw, "dailyData": to_array(raw.get("dailyData"))})

    return Call(Request(f"/tools/astronomy{coordinates_path(location)}"), parse)


def symbol_path(symbol: object) -> str:
    if not isinstance(symbol, str) or not is_symbol(symbol):
        raise InvalidArgumentError(f"Invalid weather symbol: {symbol!r}")
    return f"/tools/weatherSymbol/{symbol}.svg"


def _text(body: Any) -> str:
    return str(body)


def weather_symbol(symbol: object) -> Call[str]:
    request = Request(symbol_path(symbol), auth="optional", accept="image/svg+xml", text=True)
    return Call(request, _text)


# -- photos (experimental) ----------------------------------------------------------


def _date_string(value: object, name: str) -> str:
    if isinstance(value, datetime):
        if value.tzinfo is not None and value.utcoffset() is not None:
            value = value.astimezone(timezone.utc)
        return value.date().isoformat()
    if isinstance(value, date):
        return value.isoformat()
    if not isinstance(value, str) or not is_date_string(value):
        raise InvalidArgumentError(f"{name} must be a YYYY-MM-DD string, a date or a datetime")
    return value


def _success(body: Any, what: str) -> Json:
    raw = expect_object(body, what)
    if raw.get("status") != "success":
        status = raw.get("status")
        text = "undefined" if status is None else str(status)
        raise InvalidResponseError(f"Unexpected {what} response: status {text}")
    return raw


def photo_counts() -> Call[dict[str, int]]:
    def parse(body: Any) -> dict[str, int]:
        return expect_object(_success(body, "photo counts").get("counts"), "photo counts")

    return Call(Request(f"{_PHOTOS}/counts", auth="none"), parse)


def photo_list(
    start_date: object, end_date: object, *, wind_unit: object, units: UnitSystem | None
) -> Call[list[WeatherPhoto]]:
    def parse(body: Any) -> list[WeatherPhoto]:
        raw = expect_object(body, "photo list")
        features = [
            f.get("properties") for f in to_array(raw.get("features")) if isinstance(f, dict)
        ]
        return [cast("WeatherPhoto", p) for p in features if isinstance(p, dict)]

    length_unit = None if units is None else ("anglo" if units == "imperial" else "metrisch")
    query = {
        "startDate": _date_string(start_date, "start_date"),
        "endDate": _date_string(end_date, "end_date"),
        "format": "geojson",
        "windUnit": None if wind_unit is None else one_of(wind_unit, _WIND_UNITS, "wind_unit"),
        "lengthUnit": length_unit,
    }
    return Call(Request(f"{_PHOTOS}/list", query, auth="none"), parse)


_WIND_UNITS = ("kmh", "mph", "knot", "mps")


def photo_get(photo_id: object) -> Call[WeatherPhoto]:
    def parse(body: Any) -> WeatherPhoto:
        return cast("WeatherPhoto", expect_object(_success(body, "photo").get("photo"), "photo"))

    return Call(Request(f"{_PHOTOS}/{segment(photo_id, 'photo_id')}", auth="none"), parse)


# -- climate (experimental) -----------------------------------------------------------


def climate_stations(country: object) -> Call[ClimateStationList]:
    if not isinstance(country, str) or not is_country_code(country):
        raise InvalidArgumentError('country must be an ISO 3166-1 alpha-2 code, e.g. "DE"')

    def parse(body: Any) -> ClimateStationList:
        raw = expect_object(body, "climate stations")
        result = {"stations": to_array(raw.get("stations")), "cities": to_array(raw.get("cities"))}
        return cast("ClimateStationList", result)

    query = {"country": country.upper()}
    return Call(Request(f"{_CLIMATE}/v2/climate/map", query), parse)


def climate_search(query: object) -> Call[list[ClimateSearchResult]]:
    if not isinstance(query, str) or query.strip() == "":
        raise InvalidArgumentError("query must not be empty")

    def parse(body: Any) -> list[ClimateSearchResult]:
        return to_array(expect_collection(body, "climate search"))

    return Call(Request(f"{_CLIMATE}/climate/search", {"query": query.strip()}), parse)


def climate_station(station_id: object) -> Call[ClimateStation]:
    def parse(body: Any) -> ClimateStation:
        return cast("ClimateStation", expect_object(body, "climate station"))

    return Call(Request(f"{_CLIMATE}/climate/{segment(station_id, 'station_id')}"), parse)


def _chart(
    station_id: object,
    chart: str,
    *,
    param: object,
    start: object,
    end: object,
    reference: object,
    type: object,
    extra: Mapping[str, Any],
) -> Request:
    query = {
        "param": one_of(param, CLIMATE_PARAMETERS, "param"),
        "start": optional_int(start, "start"),
        "end": optional_int(end, "end"),
        "reference": optional_str(reference, "reference"),
        "type": optional_str(type, "type"),
        **extra,
    }
    return Request(f"{_CLIMATE}/climate/{segment(station_id, 'station_id')}/{chart}", query)


def climate_stripes(
    station_id: object,
    *,
    param: object,
    by: object,
    season: object,
    start: object,
    end: object,
    reference: object,
    type: object,
) -> Call[ClimateStripes]:
    by_value = one_of("byYear" if by is None else by, ("byYear", "bySeason"), "by")
    chart = f"stripes/{by_value}"

    def parse(body: Any) -> ClimateStripes:
        raw = expect_object(body, f"climate {chart}")
        result = {
            **raw,
            "categories": to_array(raw.get("categories")),
            "matrix": to_array(raw.get("matrix")),
        }
        return cast("ClimateStripes", result)

    extra = {"seasons": optional_str(season, "season")}
    request = _chart(
        station_id, chart, param=param, start=start, end=end, reference=reference, type=type,
        extra=extra,
    )  # fmt: skip
    return Call(request, parse)


def climate_heatmap(
    station_id: object,
    *,
    param: object,
    by: object,
    year: object,
    start: object,
    end: object,
    reference: object,
    type: object,
) -> Call[ClimateHeatmap]:
    by_value = one_of("byYear" if by is None else by, ("byYear", "byMonth"), "by")
    chart = f"heatmap/{by_value}"

    def parse(body: Any) -> ClimateHeatmap:
        return cast("ClimateHeatmap", expect_object(body, f"climate {chart}"))

    extra = {"year": optional_int(year, "year")}
    request = _chart(
        station_id, chart, param=param, start=start, end=end, reference=reference, type=type,
        extra=extra,
    )  # fmt: skip
    return Call(request, parse)


def _year(value: object) -> int:
    if not isinstance(value, int) or isinstance(value, bool):
        raise InvalidArgumentError(f"compared_years must contain integers, got {value!r}")
    return value


def climate_spaghetti(
    station_id: object,
    *,
    param: object,
    compared_years: object,
    start: object,
    end: object,
    reference: object,
    type: object,
) -> Call[ClimateSpaghetti]:
    years: list[int] | None = None
    if compared_years is not None:
        if isinstance(compared_years, (str, bytes)) or not isinstance(compared_years, Sequence):
            raise InvalidArgumentError("compared_years must be a sequence of years")
        years = [_year(y) for y in compared_years]
        if len(years) > MAX_COMPARED_YEARS:
            raise InvalidArgumentError(f"compared_years accepts at most {MAX_COMPARED_YEARS} years")
    chart = "spaghetti/daily"

    def parse(body: Any) -> ClimateSpaghetti:
        raw = expect_object(body, f"climate {chart}")
        return cast("ClimateSpaghetti", {**raw, "series": to_array(raw.get("series"))})

    request = _chart(
        station_id, chart, param=param, start=start, end=end, reference=reference, type=type,
        extra={"comparedYear": years},
    )  # fmt: skip
    return Call(request, parse)
