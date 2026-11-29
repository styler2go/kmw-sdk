"""Types of the normalized responses.

Responses are plain ``dict`` objects; these :class:`~typing.TypedDict` classes
describe them for type checkers and editors. Keys keep the API's camelCase
names. Fields the API may omit are optional keys; ``.get()`` is the safe way to
read them.

Units depend on the ``units`` option for forecasts and current weather:

============= ======================= ========================
Quantity      ``metric``              ``imperial``
============= ======================= ========================
Temperature   °C                      °F
Wind speed    **m/s** (not km/h!)     mph
Precipitation mm                      inch
Snow amount   mm water equivalent     inch water equivalent
Snow height   m                       inch
Altitude      m                       ft
============= ======================= ========================

Station observations ignore ``units``: they are always metric, with wind
speeds in **knots** and snow heights in **cm**.
"""

from __future__ import annotations

from collections.abc import Mapping
from typing import Any, Literal, TypedDict

__all__ = [
    "AdvancedForecast",
    "AdvancedForecastEntry",
    "Astronomy",
    "AstronomyDay",
    "ClimateCapability",
    "ClimateCity",
    "ClimateDailySeries",
    "ClimateFilter",
    "ClimateFilterConfig",
    "ClimateHeatmap",
    "ClimateMapStation",
    "ClimateParameter",
    "ClimateRecord",
    "ClimateSearchResult",
    "ClimateSeason",
    "ClimateSpaghetti",
    "ClimateStation",
    "ClimateStationList",
    "ClimateStripes",
    "ClimateValueType",
    "Coordinates",
    "CurrentValue",
    "CurrentWeather",
    "DailyForecast",
    "ForecastMeta",
    "ForecastModel",
    "ForecastTimeSteps",
    "LatestObservationValue",
    "Location",
    "ModelResolution",
    "ObservationTimeSteps",
    "PhotoWindUnit",
    "StandardForecast",
    "StandardForecastEntry",
    "StationAggregates",
    "StationInformation",
    "StationLatest",
    "StationObservation",
    "StationObservationAggregate",
    "StationObservations",
    "ThreeDayForecast",
    "Threshold",
    "TimeOfDayForecast",
    "Trend14Days",
    "TrendDay",
    "UnitSystem",
    "WeatherPhoto",
    "WeatherRisk",
    "WeatherSymbol",
]

# ---------------------------------------------------------------------------
# Common
# ---------------------------------------------------------------------------

UnitSystem = Literal["metric", "imperial"]
"""System of units for forecasts and current weather. See the module docs."""

Location = Mapping[str, object] | tuple[float, float]
"""A position in decimal degrees (WGS 84): ``{"lat": ..., "lon": ...}``,
``{"lat": ..., "lng": ...}`` (as used by map libraries) or a ``(lat, lon)`` tuple.

Other keys are ignored, so a :class:`StationInformation` from ``stations.search()``
or the ``coordinates`` of a location client can be passed on directly. The values
are checked at runtime."""


class Coordinates(TypedDict):
    """A validated location, as returned by ``LocationClient.coordinates``."""

    lat: float
    """Latitude in decimal degrees, -90 to 90."""
    lon: float
    """Longitude in decimal degrees, -180 to 180."""


ForecastTimeSteps = Literal["1h", "3h", "6h"]
"""Forecast resolution, which also sets the horizon: ``1h`` up to 24 hours,
``3h`` up to 120 hours, ``6h`` up to 240 hours."""

ObservationTimeSteps = Literal["10min", "1h", "1d"]
"""Station data resolution: ``10min`` raw observations of the last 6 hours,
``1h`` hourly aggregates of the last 24 hours, ``1d`` daily aggregates of the
last 7 days (local midnight to midnight)."""

ModelResolution = Literal["STANDARD", "HIGH", "SUPER_HIGH"]
"""Horizontal resolution of the forecast model: ``STANDARD`` ≥ ~10 km,
``HIGH`` ≥ ~4 km, ``SUPER_HIGH`` < ~4 km."""

WeatherSymbol = str
"""A weather symbol such as ``"partlycloudy"`` or ``"rain_night"``. Documented
symbols: cloudy, fog, freezingrain, overcast, partlycloudy, rain, raindrizzle,
rainheavy, severethunderstorm, showers, showersheavy, snow, snowheavy,
snowrain, snowrainshowers, snowshowers, snowshowersheavy, sunshine,
thunderstorm, wind, each also with a ``_night`` suffix."""

ForecastModel = str
"""A forecast model for ``forecast.three_day(model=...)``, e.g. ``"ICON-D2"``,
``"ECMWF"``, ``"GFS"``, ``"MULTIMOD"``. Omit it to let the API choose."""


class WeatherRisk(TypedDict):
    """A weather risk flagged for a day or part of a day."""

    type: str
    """``"wind"`` or ``"weather"``."""
    weatherSymbol: WeatherSymbol | None


class _ForecastMeta(TypedDict):
    lat: float
    """Latitude used for the forecast."""
    lon: float
    """Longitude used for the forecast."""
    timeZone: str
    """IANA time zone of the location, e.g. ``"Europe/Berlin"``."""
    systemOfUnits: UnitSystem
    """System of units of all values in this response."""
    run: str
    """Model run the forecast is based on (ISO 8601)."""


class ForecastMeta(_ForecastMeta, total=False):
    """Fields shared by all forecast responses."""

    alt: float | None
    """Altitude used for the forecast. Unit: m (metric) · ft (imperial)."""


# ---------------------------------------------------------------------------
# Current weather
# ---------------------------------------------------------------------------


class _StationInformation(TypedDict):
    id: str
    """Station ID, used by ``stations.latest()`` and ``stations.observations()``."""
    name: str
    lat: float
    """Latitude of the station, in decimal degrees."""
    lon: float
    """Longitude of the station, in decimal degrees."""
    alt: float
    """Altitude of the station. Unit: m."""
    precision: str
    """How precise the measurements are, e.g. ``"high"``."""
    type: str
    """Station network, e.g. ``"WMO"`` or ``"VH"`` (Vereinigte Hagel)."""


class StationInformation(_StationInformation, total=False):
    """A weather station."""

    recentlyActive: bool | None
    """Whether the station sent measurements recently."""
    distance: float | None
    """Distance to the requested location. Unit: km. Only set by ``stations.search()``."""


class _CurrentValue(TypedDict):
    dateTime: str
    """When this value was observed, analysed or forecast."""
    name: str
    """Parameter name, e.g. ``"temp"``."""
    value: float | str | bool | None
    """The value, in the unit of the forecast parameter with the same name."""


class CurrentValue(_CurrentValue, total=False):
    """One parameter of the current weather."""

    type: str | None
    """Data type reported by the API: bool, int, float, string, array or object."""
    source: str | None
    """``OBSERVATION`` (a nearby station, high precision), ``ANALYSIS`` (gridded
    analysis, Germany/Austria/Switzerland and surroundings, medium), ``FORECAST``
    (forecast model, worldwide, low to medium) or ``MIXED``."""
    station: StationInformation
    """The station that measured the value, for ``OBSERVATION`` values."""


class _CurrentWeather(TypedDict):
    lat: float
    lon: float
    systemOfUnits: UnitSystem
    data: dict[str, CurrentValue]
    """Current values keyed by parameter name. Which parameters are present
    depends on the sources available at the location, e.g. ``temp``,
    ``dewpoint``, ``pressureMsl``, ``humidityRelative``, ``windSpeed`` (m/s ·
    mph), ``windDirection``, ``windGust``, ``cloudCoverage``, ``sunHours``,
    ``precCurrent``, ``snowAmount`` (water equivalent), ``snowHeight`` (m ·
    inch), ``isDay``, ``wmoCode``, ``weatherSymbol``. Units are those of the
    forecast parameters with the same name."""


class CurrentWeather(_CurrentWeather, total=False):
    """Response of ``client.current()``."""

    alt: float | None
    """Altitude of the location. Unit: m (metric) · ft (imperial)."""


# ---------------------------------------------------------------------------
# Forecasts
# ---------------------------------------------------------------------------


class _StandardForecastEntry(TypedDict):
    dateTime: str
    """Valid time of the values."""
    isDay: bool
    """Whether it is daytime at ``dateTime``."""
    temp: float
    """Air temperature 2 m above ground. Unit: °C · °F."""


class StandardForecastEntry(_StandardForecastEntry, total=False):
    """One time step of the standard parameter package.

    Values described as "preceding timespan" cover the interval that ends at
    ``dateTime`` and whose length is the requested time step.
    """

    dewpoint: float | None
    """Dew point. Unit: °C · °F."""
    pressureMsl: float | None
    """Air pressure reduced to mean sea level. Unit: hPa (both systems)."""
    humidityRelative: float | None
    """Relative humidity. Unit: % (0-100)."""
    windSpeed: float | None
    """Average wind speed over the preceding timespan. Unit: **m/s** (metric) ·
    mph (imperial). See :func:`kmw.units.mps_to_kmh`."""
    windDirection: float | None
    """Direction the wind blows from, in degrees (0 = N, 90 = E, 180 = S, 270 = W)."""
    windGust: float | None
    """Wind gust speed over the preceding timespan. Unit: **m/s** · mph."""
    windGust3h: float | None
    """Maximum wind gust speed over the last 3 hours. Unit: **m/s** · mph."""
    cloudCoverage: float | None
    """Effective cloud coverage over the preceding timespan, in % (low clouds weigh more)."""
    sunHours: float | None
    """Sunshine duration in the preceding timespan, in hours (0.5 = 30 minutes)."""
    precCurrent: float | None
    """Precipitation (rain and snow) in this time step. Unit: mm · inch."""
    prec6h: float | None
    """Precipitation over the previous 6 hours, if available. Unit: mm · inch."""
    snowAmount: float | None
    """Snow as **water equivalent** (kg/m²), not snow depth; 1 mm is very roughly
    1 cm of fresh snow. Covers one time step, like ``precCurrent`` (not in the
    spec, confirmed with live data). Unit: mm WE · inch WE."""
    snowHeight: float | None
    """Snow depth on the ground. Unit: **m** (metric) · inch (imperial)."""


class _AdvancedForecastEntry(StandardForecastEntry):
    globalRadiation: float | None
    """Global radiation over the preceding timespan. Unit: Wh/m² (both systems)."""
    weatherSymbol: WeatherSymbol | None
    """Symbol for display purposes."""


class AdvancedForecastEntry(_AdvancedForecastEntry, total=False):
    """One time step of the advanced parameter package."""

    tempMin6h: float | None
    """Minimum 2 m temperature in the preceding 6 hours. Unit: °C · °F."""
    tempMax6h: float | None
    """Maximum 2 m temperature in the preceding 6 hours. Unit: °C · °F."""
    tempMin12h: float | None
    """Minimum 2 m temperature in the preceding 12 hours. Unit: °C · °F."""
    tempMax12h: float | None
    """Maximum 2 m temperature in the preceding 12 hours. Unit: °C · °F."""
    cloudCoverageLow: float | None
    """Low cloud coverage over the preceding timespan, in %."""
    cloudCoverageMedium: float | None
    """Medium-height cloud coverage over the preceding timespan, in %."""
    cloudCoverageHigh: float | None
    """High cloud coverage over the preceding timespan, in %."""
    prec12h: float | None
    """Precipitation over the previous 12 hours, if available. Unit: mm · inch."""
    prec24h: float | None
    """Precipitation over the previous 24 hours, if available. Unit: mm · inch."""
    precTotal: float | None
    """Precipitation since the start of the model run. Unit: mm · inch."""
    snowAmount6h: float | None
    """Snow within the last 6 hours as water equivalent. Unit: mm WE · inch WE."""
    snowAmount12h: float | None
    """Snow within the last 12 hours as water equivalent. Unit: mm WE · inch WE."""
    snowAmount24h: float | None
    """Snow within the last 24 hours as water equivalent. Unit: mm WE · inch WE."""
    wmoCode: int | None
    """Present weather code, WMO table 4677 (0-99). See :func:`kmw.units.classify_wmo_code`."""


class StandardForecast(ForecastMeta):
    """Response of ``forecast.standard()``."""

    resolution: ModelResolution
    data: list[StandardForecastEntry]
    """Time steps in chronological order."""


class AdvancedForecast(ForecastMeta):
    """Response of ``forecast.advanced()``."""

    resolution: ModelResolution
    data: list[AdvancedForecastEntry]
    """Time steps in chronological order."""


class _SummaryRequired(TypedDict):
    weatherSymbol: WeatherSymbol | None
    risks: list[WeatherRisk]
    """Weather risks during this period."""


class _SummaryValues(_SummaryRequired, total=False):
    tempMax: float | None
    """Most probable maximum 2 m temperature. Unit: °C · °F."""
    tempMin: float | None
    """Most probable minimum 2 m temperature. Unit: °C · °F."""
    precCurrent: float | None
    """Expected precipitation (rain and snow) in this period. Unit: mm · inch."""
    windGust: float | None
    """Most probable wind gust speed. Unit: **m/s** · mph."""
    windSpeed: float | None
    """Average wind speed. Unit: **m/s** · mph."""
    windDirection: float | None
    """Average direction the wind blows from, in degrees."""
    precProb: float | None
    """Probability of any precipitation, in %. Not in the spec; may disappear."""
    precProb1mm: float | None
    """Probability of at least 1 mm of precipitation, in %. Not in the spec; may disappear."""
    precProb10mm: float | None
    """Probability of at least 10 mm of precipitation, in %. Not in the spec; may disappear."""


class TimeOfDayForecast(_SummaryValues):
    """Summary for one part of a day."""

    timeOfDay: str
    """``night`` (0-6), ``morning`` (6-12), ``afternoon`` (12-18) or ``evening`` (18-24)."""
    isDay: bool
    """Whether most of this period is during daytime."""


class _DailyForecast(_SummaryValues):
    dateTime: str
    """Local date (``YYYY-MM-DD``)."""
    dayName: str
    """``today``, ``tomorrow`` or the weekday (``monday`` ... ``sunday``)."""
    timeOfDay: list[TimeOfDayForecast]
    """Night, morning, afternoon and evening, in this order."""


class DailyForecast(_DailyForecast, total=False):
    """Summary for one day."""

    sunHours: float | None
    """Most probable sunshine duration, in hours."""
    cloudCoverage: float | None
    """Effective cloud coverage, in %."""


class ThreeDayForecast(ForecastMeta):
    """Response of ``forecast.three_day()``."""

    resolution: ModelResolution
    data: list[DailyForecast]
    """Three days. Early in the day the first entry is today; later in the day
    the forecast starts with tomorrow."""


class _TrendDay(TypedDict):
    dateTime: str
    """Local date (``YYYY-MM-DD``)."""
    isWeekend: bool
    weekday: str
    """Abbreviated weekday: Mon, Tue, Wed, Thu, Fri, Sat, Sun."""
    cloudCoverageEighths: float
    """Cloud coverage in eighths (okta): 4 = 50 %."""
    cloudWord: str
    """``clear``, ``few``, ``scattered``, ``broken`` or ``overcast``."""
    weatherSymbol: WeatherSymbol | None
    risks: list[WeatherRisk]
    """Weather risks on this day."""


class TrendDay(_TrendDay, total=False):
    """One day of the 14-day trend. ``...Low``/``...High`` are the range across models."""

    tempMax: float | None
    """Most probable maximum 2 m temperature. Unit: °C · °F."""
    tempMaxLow: float | None
    tempMaxHigh: float | None
    tempMin: float | None
    """Most probable minimum 2 m temperature. Unit: °C · °F."""
    tempMinLow: float | None
    tempMinHigh: float | None
    prec: float | None
    """Most probable precipitation amount. Unit: mm · inch."""
    precLow: float | None
    precHigh: float | None
    precProb1mm: float | None
    """Probability of at least 1 mm of precipitation, in %."""
    precProb10mm: float | None
    """Probability of at least 10 mm of precipitation, in %."""
    precType: str | None
    """``rain``, ``snow`` or ``snowrain`` (sleet)."""
    precIntensity: int | None
    """1 = normal precipitation, 2 = showers, 3 = heavy showers."""
    precWord: str | None
    """Text key describing precipitation, for display or translation."""
    windGust: float | None
    """Most probable wind gust speed. Unit: **m/s** · mph."""
    windGustLow: float | None
    windGustHigh: float | None
    sunMaxPos: float | None
    """Astronomically possible sunshine duration without clouds, in hours."""
    sunHours: float | None
    """Most probable sunshine duration, in hours."""
    sunHoursRelative: float | None
    """Sunshine relative to the possible maximum, in %."""
    sunHoursLow: float | None
    sunHoursHigh: float | None
    thunderStorm: int | None
    """1 = thunderstorms expected, 2 = heavy thunderstorms expected."""


class _Trend14Days(ForecastMeta):
    nextRun: str
    """Approximate time when the next trend will be available."""
    data: list[TrendDay]


class Trend14Days(_Trend14Days):
    """Response of ``forecast.trend_14_days()``."""


# ---------------------------------------------------------------------------
# Stations (always metric, wind in knots)
# ---------------------------------------------------------------------------


class _StationHeader(TypedDict):
    stationId: str
    name: str
    lat: float | None
    """Latitude in decimal degrees (numeric strings are converted)."""
    lon: float | None
    """Longitude in decimal degrees (numeric strings are converted)."""
    ele: float | None
    """Elevation of the station. Unit: m."""


class LatestObservationValue(TypedDict):
    """One measured value of ``stations.latest()``. Units as in :class:`StationObservation`."""

    dateTime: str
    """When the value was measured."""
    name: str
    """Parameter name, e.g. ``"temp"`` or ``"windGust"``."""
    value: float | str | None


class StationLatest(_StationHeader):
    """Response of ``stations.latest()``."""

    data: dict[str, LatestObservationValue]
    """Latest value of each measured parameter, keyed by name. Always metric,
    wind speeds in **knots**."""


class Threshold(TypedDict):
    """Result of a threshold analysis requested with ``threshold=``."""

    name: str
    """Name of the analyzed parameter, e.g. ``"temp"``."""
    countAbove: int
    """Number of values above ``thresholdValue``."""
    count: int
    """Number of all measured values."""
    thresholdValue: float


class _StationObservation(TypedDict):
    dateTime: str
    """Time of the observation."""
    thresholds: dict[str, Threshold]
    """Threshold analyses requested with ``threshold=``, keyed by parameter name."""


class StationObservation(_StationObservation, total=False):
    """One raw (10-minute) observation. Always metric; wind speeds in **knots**."""

    temp: float | None
    """Temperature 2 m above ground. Unit: °C."""
    dewpoint: float | None
    """Dew point. Unit: °C."""
    wetBulbTemp: float | None
    """Wet-bulb temperature. Unit: °C."""
    windSpeed: float | None
    """Average 10-minute wind speed. Unit: **kn**."""
    windDirection: float | None
    """Direction the wind blows from, in degrees."""
    windGust: float | None
    """Wind gust speed since the last observation. Unit: **kn**."""
    windGust10m: float | None
    """Wind gust speed within 10 minutes. Unit: **kn**."""
    windGust1h: float | None
    """Wind gust speed within 1 hour. Unit: **kn**."""
    humidityRelative: float | None
    """Relative humidity. Unit: %."""
    pressureMsl: float | None
    """Air pressure at mean sea level, temperature-adjusted (QFF). Unit: hPa."""
    pressure: float | None
    """Air pressure at station level (QFE). Unit: hPa."""
    pressureChange: float | None
    """Air pressure change within 3 hours. Unit: hPa."""
    temp5cm: float | None
    """Temperature 5 cm above ground. Unit: °C."""
    temp5cmMin: float | None
    """Minimum temperature 5 cm above ground. Unit: °C."""
    tempMin: float | None
    """Minimum 2 m temperature within the last 12 hours. Unit: °C."""
    tempMax: float | None
    """Maximum 2 m temperature within the last 12 hours. Unit: °C."""
    tempMin1h: float | None
    """Minimum 2 m temperature within the last hour. Unit: °C."""
    tempMax1h: float | None
    """Maximum 2 m temperature within the last hour. Unit: °C."""
    prec: float | None
    """Precipitation during the reference period ``precHours``. Unit: mm."""
    precHours: float | None
    """Length of the reference period of ``prec``. Unit: h."""
    prec10m: float | None
    """Precipitation within 10 minutes. Unit: mm."""
    prec1h: float | None
    """Precipitation within 1 hour. Unit: mm."""
    prec6h: float | None
    """Precipitation within 6 hours. Unit: mm."""
    prec24h: float | None
    """Precipitation within 24 hours. Unit: mm."""
    snowHeight: float | None
    """Current snow depth (numeric strings are converted). Unit: **cm**."""
    globalRadiation10m: float | None
    """Global radiation within 10 minutes. Unit: kJ/m²."""
    globalRadiation1h: float | None
    """Global radiation within 1 hour. Unit: kJ/m²."""
    globalRadiation24h: float | None
    """Global radiation within 24 hours. Unit: **J/cm²** (1 J/cm² = 10 kJ/m²)."""
    leafWet: float | None
    """Leaf wetness. Unit: %."""
    soilTemp10: float | None
    """Soil temperature 10 cm below the surface. Unit: °C."""
    soilTemp20: float | None
    soilTemp80: float | None
    soilTemp120: float | None
    soilHumidity10: float | None
    """Soil humidity 10 cm below the surface. Unit: %."""
    soilHumidity20: float | None
    soilHumidity30: float | None
    soilHumidity60: float | None
    soilHumidity80: float | None
    soilHumidity120: float | None
    soilWaterPot10: float | None
    """Soil water potential (tension) 10 cm below the surface. Unit: kPa."""
    soilWaterPot30: float | None
    soilWaterPot60: float | None


class _StationObservationAggregate(TypedDict):
    dateTime: str
    """Start of the aggregated interval."""
    thresholds: dict[str, Threshold]
    """Threshold analyses requested with ``threshold=``, keyed by parameter name."""


class StationObservationAggregate(_StationObservationAggregate, total=False):
    """One hourly or daily aggregate. Always metric; wind speeds in **knots**."""

    temp: float | None
    """Latest measured temperature in this interval. Unit: °C."""
    tempMean: float | None
    """Mean temperature. Unit: °C."""
    tempMin: float | None
    tempMax: float | None
    dewpointMean: float | None
    """Mean dew point. Unit: °C."""
    precSum: float | None
    """Precipitation sum. Unit: mm."""
    precSumBest: float | None
    """Best precipitation value, possibly corrected with radar data. Unit: mm."""
    precSumModified: bool | None
    """Whether ``precSumBest`` was corrected with radar data."""
    prec24h: float | None
    """Precipitation sum of the previous 24 hours. Unit: mm."""
    snowHeightMean: float | None
    """Mean snow depth. Unit: **cm**."""
    snowHeightMin: float | None
    snowHeightMax: float | None
    wetBulbTempMean: float | None
    """Mean wet-bulb temperature. Unit: °C."""
    wetBulbTempMin: float | None
    wetBulbTempMax: float | None
    temp5cmMin: float | None
    """Minimum temperature 5 cm above ground. Unit: °C."""
    windSpeedMean: float | None
    """Mean wind speed. Unit: **kn**."""
    windSpeedMax: float | None
    """Maximum wind speed. Unit: **kn**."""
    windGustMax: float | None
    """Maximum wind gust. Unit: **kn**."""
    windDirectionMean: float | None
    """Mean direction the wind blows from, in degrees."""
    pressureMean: float | None
    """Mean air pressure at station level (QFE). Unit: hPa."""
    pressureMslMean: float | None
    """Mean air pressure at mean sea level (QFF). Unit: hPa."""
    humidityRelativeMean: float | None
    """Mean relative humidity. Unit: %."""
    globalRadiationSum: float | None
    """Sum of global radiation. Unit: kJ/m²."""
    leafWetMean: float | None
    """Mean leaf wetness. Unit: %."""
    soilTemp10Mean: float | None
    """Mean soil temperature 10 cm below the surface. Unit: °C."""
    soilTemp20Mean: float | None
    soilTemp80Mean: float | None
    soilTemp120Mean: float | None
    soilHumidity10Mean: float | None
    """Mean soil humidity 10 cm below the surface. Unit: %."""
    soilHumidity20Mean: float | None
    soilHumidity30Mean: float | None
    soilHumidity60Mean: float | None
    soilHumidity80Mean: float | None
    soilHumidity120Mean: float | None
    soilWaterPot10Mean: float | None
    """Mean soil water potential 10 cm below the surface. Unit: kPa."""
    soilWaterPot30Mean: float | None
    soilWaterPot60Mean: float | None
    qualityFlagsRaw: str | None
    """Raw quality flags of the aggregated data."""


class StationObservations(_StationHeader):
    """Response of ``stations.observations(id, "10min")``."""

    data: list[StationObservation]
    """Observations in chronological order."""


class StationAggregates(_StationHeader):
    """Response of ``stations.observations(id, "1h" | "1d")``."""

    data: list[StationObservationAggregate]
    """Aggregates in chronological order."""


# ---------------------------------------------------------------------------
# Tools
# ---------------------------------------------------------------------------


class _AstronomyDay(TypedDict):
    dateTime: str
    """Local date."""
    moonIllumination: float
    """Illuminated part of the moon. Unit: % (0-100)."""
    moonPhase: float
    """0 = new moon, 1-49 waxing, 50 = full moon, 51-99 waning."""


class AstronomyDay(_AstronomyDay, total=False):
    """Sun and moon times for one day (ISO 8601). ``None`` if the event does not
    happen (polar day or night)."""

    sunrise: str | None
    sunset: str | None
    transit: str | None
    """When the sun is at its highest point."""
    civilDawn: str | None
    """Start of civil twilight (sun 6° below the horizon)."""
    civilDusk: str | None
    nauticalDawn: str | None
    """Start of nautical twilight (sun 12° below the horizon)."""
    nauticalDusk: str | None
    astronomicalDawn: str | None
    """Start of astronomical twilight (sun 18° below the horizon)."""
    astronomicalDusk: str | None
    moonRise: str | None
    moonSet: str | None


class Astronomy(TypedDict):
    """Response of ``tools.astronomy()``."""

    lat: float
    lon: float
    timeZone: str
    """IANA time zone of the location."""
    run: str
    """When the values were calculated."""
    nextFullMoon: str
    nextNewMoon: str
    dailyData: list[AstronomyDay]
    """14 days, starting today."""


# ---------------------------------------------------------------------------
# Experimental: photos
# ---------------------------------------------------------------------------

PhotoWindUnit = Literal["kmh", "mph", "knot", "mps"]
"""Wind speed unit of the weather data attached to photos."""


class _WeatherPhoto(TypedDict):
    id: str
    name: str | None
    """Display name of the uploader."""
    datetime: str
    """When the photo was taken (as reported by the uploader)."""
    likeCount: int
    views: int
    locationName: str | None
    description: str | None
    lat: float | None
    lon: float | None
    imageId: str | None
    """Image ID on the photo CDN."""


class WeatherPhoto(_WeatherPhoto, total=False):
    """A community or DWD weather photo. **Experimental**: inferred from observed responses.

    Photos are licensed to Kachelmann GmbH and contain personal data: respect
    copyright and data protection law.
    """

    url: str | None
    """URL of the full-size image."""
    thumbnail: str | None
    """URL of a thumbnail."""
    source: str | None
    """``community`` or ``dwd``."""
    external: Any
    weatherData: Any
    """Weather report attached to the photo. Shape not documented."""
    uploadedAt: str | None
    """Upload time. Only set by ``photos.get()``."""
    cameraMake: str | None
    cameraModel: str | None
    photoOriginalTime: str | None
    exposureTime: str | float | None
    apertureValue: str | float | None
    focalLength: str | float | None
    focalLength35mm: str | float | None
    fieldOfView: str | float | None
    altitude: str | float | None
    """Altitude from EXIF."""
    isoSpeed: str | float | None


# ---------------------------------------------------------------------------
# Experimental: climate
# ---------------------------------------------------------------------------

ClimateParameter = Literal["tlmean", "rrsum", "shsum"]
"""``tlmean``: mean air temperature (°C), ``rrsum``: precipitation sum (mm),
``shsum``: sunshine duration (h)."""

ClimateSeason = Literal["spring", "summer", "autumn", "winter"]
"""Season for ``climate.stripes(by="bySeason")``."""

ClimateValueType = Literal["absolute", "difference"]
"""``absolute`` values, or the ``difference`` to the reference period."""


class _ClimateMapStation(TypedDict):
    member: str
    """Data source, e.g. ``"dwd_daily"``."""
    country: str
    """ISO 3166-1 alpha-2 country code."""
    station: str
    """Climate station ID for the other ``climate`` methods."""
    title: str
    lat: float
    lon: float
    start: str
    """First day with data."""
    years: int
    """Number of years with data."""
    availability: float
    """Share of available data, 0-1."""
    quality: float
    """Data quality, 0-1."""


class ClimateMapStation(_ClimateMapStation, total=False):
    """A station of ``climate.stations()``."""

    max: float | None
    """Highest temperature on record. Unit: °C."""
    max_time: str | None
    details: dict[str, list[dict[str, int]]]
    """Years with data per parameter: spans ``{"x": first, "x2": last}``."""


class ClimateCity(TypedDict):
    """A large city, shown on the climate map for orientation."""

    name: str
    lat: float
    lng: float
    """Longitude (named ``lng`` by the API)."""
    country: str
    population: int


class ClimateStationList(TypedDict):
    """Response of ``climate.stations()``."""

    stations: list[ClimateMapStation]
    cities: list[ClimateCity]


class _ClimateSearchResult(TypedDict):
    name: str
    """Climate station ID for the other ``climate`` methods."""
    title: str
    station_id: int
    member: str
    country: str
    start: int
    """First year with data."""
    end: int
    """Last year with data."""
    years: int
    actual_years: int
    distance: float
    """Distance to the matched place. Unit: **m**. 0 for a direct match."""
    feature: str
    """``m``: the station itself matched; ``r``: a station near a matching place."""
    source: str
    source_type: int
    match_type: int


class ClimateSearchResult(_ClimateSearchResult, total=False):
    """One hit of ``climate.search()``."""

    tlmean_avail: int
    rrsum_avail: int
    number_max: int


ClimateFilterConfig = TypedDict(
    "ClimateFilterConfig",
    {"from": int, "to": int, "default": Any, "limit": int, "values": list[str]},
    total=False,
)


class ClimateFilter(TypedDict):
    """A filter of a climate chart, as used by the website's controls."""

    param: str | list[str]
    type: str
    name: str
    config: ClimateFilterConfig


class ClimateCapability(TypedDict):
    """A chart type a climate station supports, with its parameters and filters."""

    name: str
    type: str
    """``stripes``, ``heatmap`` or ``spaghetti``."""
    parameters: list[dict[str, Any]]
    """Each with ``climatePeriods``, ``type`` (a :data:`ClimateParameter`), ``name`` and
    ``aggregation``."""
    filters: list[dict[str, Any]]
    """Each with ``groupType`` and ``filters`` (:class:`ClimateFilter`)."""


class _ClimateRecord(TypedDict):
    unit: str
    temp: float
    """The record value (named ``temp`` for every record type)."""
    date: str


class ClimateRecord(_ClimateRecord, total=False):
    """A record value of a climate station."""

    format: str


class ClimateStation(TypedDict):
    """Response of ``climate.station()``: details, capabilities and records."""

    station: dict[str, Any]
    """``details``, ``capabilities`` (:class:`ClimateCapability`), ``observations`` and
    ``stationId``."""
    records: dict[str, ClimateRecord]
    """E.g. ``max_temp``, ``min_temp``, ``rain_day``, ``rain_avg_month``."""


class ClimateStripes(TypedDict):
    """Response of ``climate.stripes()``. Rows are ``[year, categoryIndex, value]``."""

    categories: list[str]
    matrix: list[list[float | None]]
    request: dict[str, Any]


class ClimateHeatmap(TypedDict):
    """Response of ``climate.heatmap()``.

    ``matrix`` has ``monthly`` (``[year, month, value]``), ``seasonal``
    (``[year, season 0-3 = spring-winter, value]``) and ``yearly`` (``[year, 1, value]``).
    """

    type: str
    param: str
    matrix: dict[str, list[list[float | None]]]
    request: dict[str, Any]


class ClimateDailySeries(TypedDict):
    """A daily series of one year. Points are ``[dayOfYear, value]``."""

    name: int
    """The year."""
    selected: bool
    """Whether this year was requested in ``compared_years``."""
    data: list[list[float | None]]


class ClimateSpaghetti(TypedDict):
    """Response of ``climate.spaghetti()``: one line per year plus the reference period."""

    series: list[ClimateDailySeries]
    reference: dict[str, Any]
    """``name`` (the reference period) and ``data`` (``[dayOfYear, value]`` points)."""
    request: dict[str, Any]
