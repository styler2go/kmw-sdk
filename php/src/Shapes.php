<?php

declare(strict_types=1);

namespace Kmw\Sdk;

/**
 * PHPStan array shapes of all normalized results, in one place.
 *
 * Import them in your own code with
 * `@phpstan-import-type StandardForecast from \Kmw\Sdk\Shapes`.
 *
 * Conventions:
 * - Units are noted as `// metric | imperial`. Forecast and current values
 *   follow the client's `units`; station observations are always metric with
 *   wind speeds in knots.
 * - Wind speeds in forecasts are in **m/s** (metric), not km/h. See Units.
 * - Keys marked `?` may be missing; most values may also be null.
 * - Every shape is unsealed (`...<string, mixed>`): fields the API adds later
 *   are passed through.
 * - Date-times are ISO 8601 strings, dates are `YYYY-MM-DD`.
 *
 * This class only carries type information and cannot be instantiated.
 *
 * @phpstan-type Num int|float
 * @phpstan-type UnitSystem 'metric'|'imperial'
 * @phpstan-type WeatherRisk array{
 *     type: 'wind'|'weather'|string,
 *     weatherSymbol: string|null,
 *     ...<string, mixed>
 * }
 *
 * @phpstan-type StandardForecastEntry array{
 *     dateTime: string,
 *     isDay: bool,
 *     temp: Num,                   // °C | °F
 *     dewpoint?: Num|null,         // °C | °F
 *     pressureMsl?: Num|null,      // hPa
 *     humidityRelative?: Num|null, // %
 *     windSpeed?: Num|null,        // m/s | mph, mean over the preceding time step
 *     windDirection?: Num|null,    // degrees, 0 = N, 90 = E
 *     windGust?: Num|null,         // m/s | mph
 *     windGust3h?: Num|null,       // m/s | mph, maximum of the last 3 hours
 *     cloudCoverage?: Num|null,    // %
 *     sunHours?: Num|null,         // h in the preceding time step
 *     precCurrent?: Num|null,      // mm | inch in the current time step
 *     prec6h?: Num|null,           // mm | inch
 *     snowAmount?: Num|null,       // mm | inch water equivalent per time step, not snow depth
 *     snowHeight?: Num|null,       // m | inch
 *     ...<string, mixed>
 * }
 * @phpstan-type AdvancedForecastEntry array{
 *     dateTime: string,
 *     isDay: bool,
 *     temp: Num,                      // °C | °F
 *     dewpoint?: Num|null,            // °C | °F
 *     pressureMsl?: Num|null,         // hPa
 *     humidityRelative?: Num|null,    // %
 *     windSpeed?: Num|null,           // m/s | mph
 *     windDirection?: Num|null,       // degrees
 *     windGust?: Num|null,            // m/s | mph
 *     windGust3h?: Num|null,          // m/s | mph
 *     cloudCoverage?: Num|null,       // %
 *     sunHours?: Num|null,            // h
 *     precCurrent?: Num|null,         // mm | inch
 *     prec6h?: Num|null,              // mm | inch
 *     snowAmount?: Num|null,          // mm | inch water equivalent
 *     snowHeight?: Num|null,          // m | inch
 *     tempMin6h?: Num|null,           // °C | °F
 *     tempMax6h?: Num|null,           // °C | °F
 *     tempMin12h?: Num|null,          // °C | °F
 *     tempMax12h?: Num|null,          // °C | °F
 *     cloudCoverageLow?: Num|null,    // %
 *     cloudCoverageMedium?: Num|null, // %
 *     cloudCoverageHigh?: Num|null,   // %
 *     globalRadiation?: Num|null,     // Wh/m²
 *     prec12h?: Num|null,             // mm | inch
 *     prec24h?: Num|null,             // mm | inch
 *     precTotal?: Num|null,           // mm | inch since the start of the model run
 *     snowAmount6h?: Num|null,        // mm | inch water equivalent
 *     snowAmount12h?: Num|null,       // mm | inch water equivalent
 *     snowAmount24h?: Num|null,       // mm | inch water equivalent
 *     wmoCode?: Num|null,             // WMO table 4677, see Units::classifyWmoCode()
 *     weatherSymbol?: string|null,
 *     ...<string, mixed>
 * }
 * @phpstan-type StandardForecast array{
 *     lat: Num,
 *     lon: Num,
 *     alt?: Num|null, // m | ft
 *     timeZone: string,
 *     systemOfUnits: UnitSystem,
 *     run: string,
 *     resolution: 'STANDARD'|'HIGH'|'SUPER_HIGH'|string,
 *     data: list<StandardForecastEntry>,
 *     ...<string, mixed>
 * }
 * @phpstan-type AdvancedForecast array{
 *     lat: Num,
 *     lon: Num,
 *     alt?: Num|null, // m | ft
 *     timeZone: string,
 *     systemOfUnits: UnitSystem,
 *     run: string,
 *     resolution: 'STANDARD'|'HIGH'|'SUPER_HIGH'|string,
 *     data: list<AdvancedForecastEntry>,
 *     ...<string, mixed>
 * }
 * @phpstan-type TimeOfDayForecast array{
 *     timeOfDay: 'night'|'morning'|'afternoon'|'evening'|string,
 *     isDay: bool,
 *     tempMax?: Num|null,       // °C | °F
 *     tempMin?: Num|null,       // °C | °F
 *     precCurrent?: Num|null,   // mm | inch
 *     windGust?: Num|null,      // m/s | mph
 *     windSpeed?: Num|null,     // m/s | mph
 *     windDirection?: Num|null, // degrees
 *     precProb?: Num|null,      // %, undocumented
 *     precProb1mm?: Num|null,   // %, undocumented
 *     precProb10mm?: Num|null,  // %, undocumented
 *     weatherSymbol?: string|null,
 *     risks: list<WeatherRisk>,
 *     ...<string, mixed>
 * }
 * @phpstan-type DailyForecast array{
 *     dateTime: string,
 *     dayName: string,          // "today", "tomorrow" or the weekday
 *     tempMax?: Num|null,       // °C | °F
 *     tempMin?: Num|null,       // °C | °F
 *     precCurrent?: Num|null,   // mm | inch
 *     windGust?: Num|null,      // m/s | mph
 *     windSpeed?: Num|null,     // m/s | mph
 *     windDirection?: Num|null, // degrees
 *     sunHours?: Num|null,      // h
 *     cloudCoverage?: Num|null, // %
 *     precProb?: Num|null,      // %, undocumented
 *     precProb1mm?: Num|null,   // %, undocumented
 *     precProb10mm?: Num|null,  // %, undocumented
 *     weatherSymbol?: string|null,
 *     risks: list<WeatherRisk>,
 *     timeOfDay: list<TimeOfDayForecast>,
 *     ...<string, mixed>
 * }
 * @phpstan-type ThreeDayForecast array{
 *     lat: Num,
 *     lon: Num,
 *     alt?: Num|null, // m | ft
 *     timeZone: string,
 *     systemOfUnits: UnitSystem,
 *     run: string,
 *     resolution: 'STANDARD'|'HIGH'|'SUPER_HIGH'|string,
 *     data: list<DailyForecast>,
 *     ...<string, mixed>
 * }
 * @phpstan-type TrendDay array{
 *     dateTime: string,
 *     isWeekend: bool,
 *     weekday: string,             // Mon, Tue, …
 *     tempMax?: Num|null,          // °C | °F
 *     tempMaxLow?: Num|null,       // °C | °F
 *     tempMaxHigh?: Num|null,      // °C | °F
 *     tempMin?: Num|null,          // °C | °F
 *     tempMinLow?: Num|null,       // °C | °F
 *     tempMinHigh?: Num|null,      // °C | °F
 *     prec?: Num|null,             // mm | inch
 *     precLow?: Num|null,          // mm | inch
 *     precHigh?: Num|null,         // mm | inch
 *     precProb1mm?: Num|null,      // %
 *     precProb10mm?: Num|null,     // %
 *     precType?: string|null,      // rain, snow or snowrain
 *     precIntensity?: Num|null,    // 1 normal, 2 showers, 3 heavy showers
 *     precWord?: string|null,
 *     windGust?: Num|null,         // m/s | mph
 *     windGustLow?: Num|null,      // m/s | mph
 *     windGustHigh?: Num|null,     // m/s | mph
 *     sunMaxPos?: Num|null,        // h
 *     sunHours?: Num|null,         // h
 *     sunHoursRelative?: Num|null, // %
 *     sunHoursLow?: Num|null,      // h
 *     sunHoursHigh?: Num|null,     // h
 *     cloudCoverageEighths?: Num,  // okta, 4 = 50 %
 *     cloudWord?: string,          // clear, few, scattered, broken, overcast
 *     thunderStorm?: Num|null,     // 1 thunderstorms, 2 heavy thunderstorms
 *     weatherSymbol?: string|null,
 *     risks: list<WeatherRisk>,
 *     ...<string, mixed>
 * }
 * @phpstan-type Trend14Days array{
 *     lat: Num,
 *     lon: Num,
 *     alt?: Num|null, // m | ft
 *     timeZone: string,
 *     systemOfUnits: UnitSystem,
 *     run: string,
 *     nextRun: string,
 *     data: list<TrendDay>,
 *     ...<string, mixed>
 * }
 *
 * @phpstan-type StationInformation array{
 *     id: string,
 *     name: string,
 *     lat: Num,
 *     lon: Num,
 *     alt: Num,      // m
 *     precision: string,
 *     type: string,  // network, e.g. WMO
 *     recentlyActive?: bool|null,
 *     distance?: Num|null, // km, only set by stations->search()
 *     ...<string, mixed>
 * }
 * @phpstan-type CurrentValue array{
 *     dateTime: string,
 *     name: string,
 *     value: Num|string|bool|null, // unit of the forecast parameter with the same name
 *     type?: string|null,
 *     source?: 'OBSERVATION'|'ANALYSIS'|'FORECAST'|'MIXED'|string|null,
 *     station?: array<string, mixed>,
 *     ...<string, mixed>
 * }
 * @phpstan-type CurrentWeather array{
 *     lat: Num,
 *     lon: Num,
 *     alt?: Num|null, // m | ft
 *     systemOfUnits: UnitSystem,
 *     data: array<string, CurrentValue>, // keyed by parameter name, e.g. temp, windSpeed
 *     ...<string, mixed>
 * }
 *
 * @phpstan-type LatestObservationValue array{
 *     dateTime: string,
 *     name: string,
 *     value: Num|string|null, // metric, wind in knots
 *     ...<string, mixed>
 * }
 * @phpstan-type StationLatest array{
 *     stationId: string,
 *     name: string,
 *     lat: Num|null,
 *     lon: Num|null,
 *     ele: Num|null, // m
 *     data: array<string, LatestObservationValue>,
 *     ...<string, mixed>
 * }
 * @phpstan-type Threshold array{
 *     name: string,
 *     countAbove: int,
 *     count: int,
 *     thresholdValue: Num,
 *     ...<string, mixed>
 * }
 * @phpstan-type StationObservation array{
 *     dateTime: string,
 *     temp?: Num|null,               // °C
 *     dewpoint?: Num|null,           // °C
 *     wetBulbTemp?: Num|null,        // °C
 *     windSpeed?: Num|null,          // kn
 *     windDirection?: Num|null,      // degrees
 *     windGust?: Num|null,           // kn
 *     windGust10m?: Num|null,        // kn
 *     windGust1h?: Num|null,         // kn
 *     humidityRelative?: Num|null,   // %
 *     pressureMsl?: Num|null,        // hPa (QFF)
 *     pressure?: Num|null,           // hPa (QFE)
 *     pressureChange?: Num|null,     // hPa in 3 hours
 *     temp5cm?: Num|null,            // °C
 *     temp5cmMin?: Num|null,         // °C
 *     tempMin?: Num|null,            // °C, last 12 hours
 *     tempMax?: Num|null,            // °C, last 12 hours
 *     tempMin1h?: Num|null,          // °C
 *     tempMax1h?: Num|null,          // °C
 *     prec?: Num|null,               // mm in precHours
 *     precHours?: Num|null,          // h
 *     prec10m?: Num|null,            // mm
 *     prec1h?: Num|null,             // mm
 *     prec6h?: Num|null,             // mm
 *     prec24h?: Num|null,            // mm
 *     snowHeight?: Num|null,         // cm
 *     globalRadiation10m?: Num|null, // kJ/m²
 *     globalRadiation1h?: Num|null,  // kJ/m²
 *     globalRadiation24h?: Num|null, // J/cm² (1 J/cm² = 10 kJ/m²)
 *     leafWet?: Num|null,            // %
 *     soilTemp10?: Num|null,         // °C
 *     soilTemp20?: Num|null,         // °C
 *     soilTemp80?: Num|null,         // °C
 *     soilTemp120?: Num|null,        // °C
 *     soilHumidity10?: Num|null,     // %
 *     soilHumidity20?: Num|null,     // %
 *     soilHumidity30?: Num|null,     // %
 *     soilHumidity60?: Num|null,     // %
 *     soilHumidity80?: Num|null,     // %
 *     soilHumidity120?: Num|null,    // %
 *     soilWaterPot10?: Num|null,     // kPa
 *     soilWaterPot30?: Num|null,     // kPa
 *     soilWaterPot60?: Num|null,     // kPa
 *     thresholds: array<string, Threshold>,
 *     ...<string, mixed>
 * }
 * @phpstan-type StationObservationAggregate array{
 *     dateTime: string,
 *     temp?: Num|null,                 // °C
 *     tempMean?: Num|null,             // °C
 *     tempMin?: Num|null,              // °C
 *     tempMax?: Num|null,              // °C
 *     dewpointMean?: Num|null,         // °C
 *     precSum?: Num|null,              // mm
 *     precSumBest?: Num|null,          // mm
 *     precSumModified?: bool|null,
 *     prec24h?: Num|null,              // mm
 *     snowHeightMean?: Num|null,       // cm
 *     snowHeightMin?: Num|null,        // cm
 *     snowHeightMax?: Num|null,        // cm
 *     wetBulbTempMean?: Num|null,      // °C
 *     wetBulbTempMin?: Num|null,       // °C
 *     wetBulbTempMax?: Num|null,       // °C
 *     temp5cmMin?: Num|null,           // °C
 *     windSpeedMean?: Num|null,        // kn
 *     windSpeedMax?: Num|null,         // kn
 *     windGustMax?: Num|null,          // kn
 *     windDirectionMean?: Num|null,    // degrees
 *     pressureMean?: Num|null,         // hPa (QFE)
 *     pressureMslMean?: Num|null,      // hPa (QFF)
 *     humidityRelativeMean?: Num|null, // %
 *     globalRadiationSum?: Num|null,   // kJ/m²
 *     leafWetMean?: Num|null,          // %
 *     qualityFlagsRaw?: string|null,
 *     thresholds: array<string, Threshold>,
 *     ...<string, mixed>
 * }
 * @phpstan-type StationObservations array{
 *     stationId: string,
 *     name: string,
 *     lat: Num|null,
 *     lon: Num|null,
 *     ele: Num|null, // m
 *     data: list<StationObservation>|list<StationObservationAggregate>, // 10min: raw values, 1h/1d: aggregates
 *     ...<string, mixed>
 * }
 *
 * @phpstan-type AstronomyDay array{
 *     dateTime: string,
 *     sunrise?: string|null,
 *     sunset?: string|null,
 *     transit?: string|null,
 *     civilDawn?: string|null,
 *     civilDusk?: string|null,
 *     nauticalDawn?: string|null,
 *     nauticalDusk?: string|null,
 *     astronomicalDawn?: string|null,
 *     astronomicalDusk?: string|null,
 *     moonIllumination: Num, // %
 *     moonPhase: Num,        // 0 new moon, 50 full moon, up to 99
 *     moonRise?: string|null,
 *     moonSet?: string|null,
 *     ...<string, mixed>
 * }
 * @phpstan-type Astronomy array{
 *     lat: Num,
 *     lon: Num,
 *     timeZone: string,
 *     run: string,
 *     nextFullMoon: string,
 *     nextNewMoon: string,
 *     dailyData: list<AstronomyDay>, // 14 days, starting today
 *     ...<string, mixed>
 * }
 *
 * @phpstan-type ClimateMapStation array{
 *     member: string,
 *     country: string,
 *     station: string, // climate station ID, e.g. "dwd-00000"
 *     title: string,
 *     lat: Num,
 *     lon: Num,
 *     start: string,
 *     max?: Num|null,  // °C
 *     max_time?: string|null,
 *     years: Num,
 *     availability: Num, // 0–1
 *     quality: Num,      // 0–1
 *     details?: array<string, list<array{x: int, x2: int}>>,
 *     ...<string, mixed>
 * }
 * @phpstan-type ClimateCity array{
 *     name: string,
 *     lat: Num,
 *     lng: Num,
 *     country: string,
 *     population: Num,
 *     ...<string, mixed>
 * }
 * @phpstan-type ClimateStationList array{
 *     stations: list<ClimateMapStation>,
 *     cities: list<ClimateCity>
 * }
 * @phpstan-type ClimateSearchResult array{
 *     name: string, // climate station ID, e.g. "dwd-00000"
 *     title: string,
 *     station_id: int,
 *     member: string,
 *     country: string,
 *     start: int,
 *     end: int,
 *     years: int,
 *     actual_years: int,
 *     distance: Num, // m, 0 for a direct match
 *     feature: string,
 *     source: string,
 *     ...<string, mixed>
 * }
 * @phpstan-type ClimateStation array{
 *     station: array{
 *         details: array<string, mixed>,
 *         capabilities: list<array<string, mixed>>,
 *         observations: array<string, mixed>,
 *         ...<string, mixed>
 *     },
 *     records: array<string, array{unit: string, temp: Num, date: string, ...<string, mixed>}>,
 *     ...<string, mixed>
 * }
 * @phpstan-type ClimateStripes array{
 *     categories: list<string>,
 *     matrix: list<array{0: int, 1: int, 2: Num|null}>, // [year, categoryIndex, value]; °C, mm or h
 *     request: array<string, mixed>,
 *     ...<string, mixed>
 * }
 * @phpstan-type ClimateHeatmap array{
 *     type: string,
 *     param: string,
 *     matrix: array{
 *         monthly?: list<array{0: int, 1: int, 2: Num|null}>,  // [year, month 1–12, value]
 *         seasonal?: list<array{0: int, 1: int, 2: Num|null}>, // [year, season 0 spring … 3 winter, value]
 *         yearly?: list<array{0: int, 1: int, 2: Num|null}>,   // [year, 1, value]
 *         ...<string, mixed>
 *     },
 *     request: array<string, mixed>,
 *     ...<string, mixed>
 * }
 * @phpstan-type ClimateSpaghetti array{
 *     series: list<array{name: int, selected: bool, data: list<array{0: int, 1: Num|null}>, ...<string, mixed>}>, // [dayOfYear, value]
 *     reference: array{name: string, data: list<array{0: int, 1: Num|null}>, ...<string, mixed>},
 *     request: array<string, mixed>,
 *     ...<string, mixed>
 * }
 *
 * @phpstan-type WeatherPhoto array{
 *     id: string,
 *     name: string|null, // display name of the uploader
 *     datetime: string,
 *     likeCount: int,
 *     views: int,
 *     locationName: string|null,
 *     description: string|null,
 *     lat: Num|null,
 *     lon: Num|null,
 *     imageId: string|null,
 *     url?: string|null,
 *     thumbnail?: string|null,
 *     source?: string|null, // community or dwd
 *     external?: mixed,
 *     weatherData?: mixed,
 *     uploadedAt?: string|null, // only set by photos->get()
 *     cameraMake?: string|null,
 *     cameraModel?: string|null,
 *     photoOriginalTime?: string|null,
 *     exposureTime?: string|Num|null,
 *     apertureValue?: string|Num|null,
 *     focalLength?: string|Num|null,
 *     focalLength35mm?: string|Num|null,
 *     fieldOfView?: string|Num|null,
 *     altitude?: string|Num|null,
 *     isoSpeed?: string|Num|null,
 *     ...<string, mixed>
 * }
 */
final class Shapes
{
    private function __construct() {}
}
