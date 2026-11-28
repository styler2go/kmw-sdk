import type { DateTimeString } from "./common.js";

/**
 * Resolution of station observations. It also determines how much history
 * the API returns:
 *
 * | `timeSteps` | Values                     | History  |
 * | ----------- | -------------------------- | -------- |
 * | `"10min"`   | raw observations           | 6 hours  |
 * | `"1h"`      | hourly aggregates          | 24 hours |
 * | `"1d"`      | daily aggregates (local midnight to midnight) | 7 days |
 *
 * Aggregates are *not* climatological values: they are also computed when
 * only some measurements of the interval are present.
 */
export type ObservationTimeSteps = "10min" | "1h" | "1d";

/** A weather station. */
export interface StationInformation {
  /** Station ID, used by `stations.latest()` and `stations.observations()`. */
  readonly id: string;
  readonly name: string;
  /** Latitude of the station, in decimal degrees. */
  readonly lat: number;
  /** Longitude of the station, in decimal degrees. */
  readonly lon: number;
  /** Altitude of the station. Unit: m. */
  readonly alt: number;
  /** How precise the measurements are, e.g. `"high"`. Some amateur stations are less precise. */
  readonly precision: string;
  /** Station network, e.g. `"WMO"` or `"VH"` (Vereinigte Hagel). */
  readonly type: string;
  /** Whether the station sent measurements recently. */
  readonly recentlyActive?: boolean | null;
  /** Distance to the requested location. Unit: km. Only set by `stations.search()`. */
  readonly distance?: number | null;
}

/** Station fields shared by all observation responses. */
export interface StationHeader {
  readonly stationId: string;
  readonly name: string;
  /** Latitude in decimal degrees (numeric strings are converted to numbers). */
  readonly lat: number | null;
  /** Longitude in decimal degrees (numeric strings are converted to numbers). */
  readonly lon: number | null;
  /** Elevation of the station. Unit: m. */
  readonly ele: number | null;
}

/** One measured value of `stations.latest()`. Units as in {@link StationObservation}. */
export interface LatestObservationValue {
  /** When the value was measured. */
  readonly dateTime: DateTimeString;
  /** Parameter name, e.g. `"temp"` or `"windGust"`. */
  readonly name: string;
  readonly value: number | string | null;
}

/** Response of `stations.latest()`. */
export interface StationLatest extends StationHeader {
  /**
   * Latest value of each measured parameter, keyed by parameter name. Units
   * are always metric, wind speeds in **knots**, see {@link StationObservation}.
   */
  readonly data: Readonly<Record<string, LatestObservationValue>>;
}

/** Result of a threshold analysis requested with the `threshold` option. */
export interface Threshold {
  /** Name of the analyzed parameter, e.g. `"temp"`. */
  readonly name: string;
  /** Number of values above `thresholdValue`. */
  readonly countAbove: number;
  /** Number of all measured values. */
  readonly count: number;
  /** Threshold that was used. */
  readonly thresholdValue: number;
}

/**
 * One raw (10-minute) station observation. Station values are **always
 * metric** regardless of the client's `units`; wind speeds are in **knots**.
 * Use `knotsToKmh()` / `knotsToMps()` to convert.
 */
export interface StationObservation {
  /** Time of the observation. */
  readonly dateTime: DateTimeString;
  /** Temperature 2 m above ground. Unit: °C. */
  readonly temp?: number | null;
  /** Dew point. Unit: °C. */
  readonly dewpoint?: number | null;
  /** Wet-bulb temperature. Unit: °C. */
  readonly wetBulbTemp?: number | null;
  /** Average 10-minute wind speed. Unit: **kn**. */
  readonly windSpeed?: number | null;
  /** Direction the wind blows from, in degrees (0 = N, 90 = E, 180 = S, 270 = W). */
  readonly windDirection?: number | null;
  /** Wind gust speed since the last observation. Unit: **kn**. */
  readonly windGust?: number | null;
  /** Wind gust speed within 10 minutes. Unit: **kn**. */
  readonly windGust10m?: number | null;
  /** Wind gust speed within 1 hour. Unit: **kn**. */
  readonly windGust1h?: number | null;
  /** Relative humidity. Unit: %. */
  readonly humidityRelative?: number | null;
  /** Air pressure reduced to mean sea level, temperature-adjusted (QFF). Unit: hPa. */
  readonly pressureMsl?: number | null;
  /** Air pressure at station level (QFE). Unit: hPa. */
  readonly pressure?: number | null;
  /** Air pressure change within 3 hours. Unit: hPa. */
  readonly pressureChange?: number | null;
  /** Temperature 5 cm above ground. Unit: °C. */
  readonly temp5cm?: number | null;
  /** Minimum temperature 5 cm above ground. Unit: °C. */
  readonly temp5cmMin?: number | null;
  /** Minimum temperature 2 m above ground within the last 12 hours. Unit: °C. */
  readonly tempMin?: number | null;
  /** Maximum temperature 2 m above ground within the last 12 hours. Unit: °C. */
  readonly tempMax?: number | null;
  /** Minimum temperature 2 m above ground within the last hour. Unit: °C. */
  readonly tempMin1h?: number | null;
  /** Maximum temperature 2 m above ground within the last hour. Unit: °C. */
  readonly tempMax1h?: number | null;
  /** Precipitation during the reference period `precHours`. Unit: mm. */
  readonly prec?: number | null;
  /** Length of the reference period of `prec`. Unit: h. */
  readonly precHours?: number | null;
  /** Precipitation within 10 minutes. Unit: mm. */
  readonly prec10m?: number | null;
  /** Precipitation within 1 hour. Unit: mm. */
  readonly prec1h?: number | null;
  /** Precipitation within 6 hours. Unit: mm. */
  readonly prec6h?: number | null;
  /** Precipitation within 24 hours. Unit: mm. */
  readonly prec24h?: number | null;
  /** Current snow depth (numeric strings are converted to numbers). Unit: **cm**. */
  readonly snowHeight?: number | null;
  /** Global radiation within 10 minutes. Unit: kJ/m². */
  readonly globalRadiation10m?: number | null;
  /** Global radiation within 1 hour. Unit: kJ/m². */
  readonly globalRadiation1h?: number | null;
  /** Global radiation within 24 hours. Unit: **J/cm²** (1 J/cm² = 10 kJ/m²). */
  readonly globalRadiation24h?: number | null;
  /** Leaf wetness. Unit: %. */
  readonly leafWet?: number | null;
  /** Soil temperature 10 cm below the surface. Unit: °C. */
  readonly soilTemp10?: number | null;
  /** Soil temperature 20 cm below the surface. Unit: °C. */
  readonly soilTemp20?: number | null;
  /** Soil temperature 80 cm below the surface. Unit: °C. */
  readonly soilTemp80?: number | null;
  /** Soil temperature 120 cm below the surface. Unit: °C. */
  readonly soilTemp120?: number | null;
  /** Soil humidity 10 cm below the surface. Unit: %. */
  readonly soilHumidity10?: number | null;
  /** Soil humidity 20 cm below the surface. Unit: %. */
  readonly soilHumidity20?: number | null;
  /** Soil humidity 30 cm below the surface. Unit: %. */
  readonly soilHumidity30?: number | null;
  /** Soil humidity 60 cm below the surface. Unit: %. */
  readonly soilHumidity60?: number | null;
  /** Soil humidity 80 cm below the surface. Unit: %. */
  readonly soilHumidity80?: number | null;
  /** Soil humidity 120 cm below the surface. Unit: %. */
  readonly soilHumidity120?: number | null;
  /** Soil water potential (tension) 10 cm below the surface. Unit: kPa. */
  readonly soilWaterPot10?: number | null;
  /** Soil water potential (tension) 30 cm below the surface. Unit: kPa. */
  readonly soilWaterPot30?: number | null;
  /** Soil water potential (tension) 60 cm below the surface. Unit: kPa. */
  readonly soilWaterPot60?: number | null;
  /** Threshold analyses requested with the `threshold` option, keyed by parameter name. */
  readonly thresholds: Readonly<Record<string, Threshold>>;
}

/**
 * One hourly or daily aggregate of station observations. Always metric;
 * wind speeds in **knots**.
 */
export interface StationObservationAggregate {
  /** Start of the aggregated interval. */
  readonly dateTime: DateTimeString;
  /** Latest measured temperature in this interval. Unit: °C. */
  readonly temp?: number | null;
  /** Mean temperature. Unit: °C. */
  readonly tempMean?: number | null;
  /** Minimum temperature. Unit: °C. */
  readonly tempMin?: number | null;
  /** Maximum temperature. Unit: °C. */
  readonly tempMax?: number | null;
  /** Mean dew point. Unit: °C. */
  readonly dewpointMean?: number | null;
  /** Precipitation sum. Unit: mm. */
  readonly precSum?: number | null;
  /** Best precipitation value, possibly corrected with radar data. Unit: mm. */
  readonly precSumBest?: number | null;
  /** Whether `precSumBest` was corrected with radar data. */
  readonly precSumModified?: boolean | null;
  /** Precipitation sum of the previous 24 hours. Unit: mm. */
  readonly prec24h?: number | null;
  /** Mean snow depth. Unit: **cm**. */
  readonly snowHeightMean?: number | null;
  /** Minimum snow depth. Unit: **cm**. */
  readonly snowHeightMin?: number | null;
  /** Maximum snow depth. Unit: **cm**. */
  readonly snowHeightMax?: number | null;
  /** Mean wet-bulb temperature. Unit: °C. */
  readonly wetBulbTempMean?: number | null;
  /** Minimum wet-bulb temperature. Unit: °C. */
  readonly wetBulbTempMin?: number | null;
  /** Maximum wet-bulb temperature. Unit: °C. */
  readonly wetBulbTempMax?: number | null;
  /** Minimum temperature 5 cm above ground. Unit: °C. */
  readonly temp5cmMin?: number | null;
  /** Mean wind speed. Unit: **kn**. */
  readonly windSpeedMean?: number | null;
  /** Maximum wind speed. Unit: **kn**. */
  readonly windSpeedMax?: number | null;
  /** Maximum wind gust. Unit: **kn**. */
  readonly windGustMax?: number | null;
  /** Mean direction the wind blows from, in degrees (0 = N, 90 = E). */
  readonly windDirectionMean?: number | null;
  /** Mean air pressure at station level (QFE). Unit: hPa. */
  readonly pressureMean?: number | null;
  /** Mean air pressure at mean sea level (QFF). Unit: hPa. */
  readonly pressureMslMean?: number | null;
  /** Mean relative humidity. Unit: %. */
  readonly humidityRelativeMean?: number | null;
  /** Sum of global radiation. Unit: kJ/m². */
  readonly globalRadiationSum?: number | null;
  /** Mean leaf wetness. Unit: %. */
  readonly leafWetMean?: number | null;
  /** Mean soil temperature 10 cm below the surface. Unit: °C. */
  readonly soilTemp10Mean?: number | null;
  /** Mean soil temperature 20 cm below the surface. Unit: °C. */
  readonly soilTemp20Mean?: number | null;
  /** Mean soil temperature 80 cm below the surface. Unit: °C. */
  readonly soilTemp80Mean?: number | null;
  /** Mean soil temperature 120 cm below the surface. Unit: °C. */
  readonly soilTemp120Mean?: number | null;
  /** Mean soil humidity 10 cm below the surface. Unit: %. */
  readonly soilHumidity10Mean?: number | null;
  /** Mean soil humidity 20 cm below the surface. Unit: %. */
  readonly soilHumidity20Mean?: number | null;
  /** Mean soil humidity 30 cm below the surface. Unit: %. */
  readonly soilHumidity30Mean?: number | null;
  /** Mean soil humidity 60 cm below the surface. Unit: %. */
  readonly soilHumidity60Mean?: number | null;
  /** Mean soil humidity 80 cm below the surface. Unit: %. */
  readonly soilHumidity80Mean?: number | null;
  /** Mean soil humidity 120 cm below the surface. Unit: %. */
  readonly soilHumidity120Mean?: number | null;
  /** Mean soil water potential 10 cm below the surface. Unit: kPa. */
  readonly soilWaterPot10Mean?: number | null;
  /** Mean soil water potential 30 cm below the surface. Unit: kPa. */
  readonly soilWaterPot30Mean?: number | null;
  /** Mean soil water potential 60 cm below the surface. Unit: kPa. */
  readonly soilWaterPot60Mean?: number | null;
  /** Threshold analyses requested with the `threshold` option, keyed by parameter name. */
  readonly thresholds: Readonly<Record<string, Threshold>>;
  /** Raw quality flags of the aggregated data. */
  readonly qualityFlagsRaw?: string | null;
}

/** Response of `stations.observations(id, "10min")`. */
export interface StationObservations extends StationHeader {
  /** Observations in chronological order. */
  readonly data: StationObservation[];
}

/** Response of `stations.observations(id, "1h" | "1d")`. */
export interface StationObservationAggregates extends StationHeader {
  /** Aggregates in chronological order. */
  readonly data: StationObservationAggregate[];
}

/** Response type of `stations.observations()` for the given resolution. */
export type ObservationsFor<T extends ObservationTimeSteps> = T extends "10min"
  ? StationObservations
  : StationObservationAggregates;
