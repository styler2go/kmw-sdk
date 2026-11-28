import type { DateTimeString, UnitSystem, WeatherSymbol } from "./common.js";
import type { StationInformation } from "./stations.js";

/** Where a current-weather value comes from. */
export type CurrentValueSource = "OBSERVATION" | "ANALYSIS" | "FORECAST" | "MIXED";

/** Data type of a current-weather value as reported by the API. */
export type CurrentValueType = "bool" | "int" | "float" | "string" | "array" | "object";

/** One parameter of the current weather. */
export interface CurrentValue<T extends number | string | boolean = number | string | boolean> {
  /** When this value was observed, analysed or forecast. */
  readonly dateTime: DateTimeString;
  /** Parameter name, e.g. `"temp"`. */
  readonly name: string;
  /** The value. Its unit is the unit of the forecast parameter with the same name. */
  readonly value: T | null;
  readonly type?: CurrentValueType | null;
  /**
   * Source of the value:
   * - `OBSERVATION`: a nearby weather station (high precision)
   * - `ANALYSIS`: gridded analysis, Germany/Austria/Switzerland and surroundings (medium)
   * - `FORECAST`: forecast model, worldwide (low to medium)
   */
  readonly source?: CurrentValueSource | null;
  /** The station that measured the value, for `OBSERVATION` values. */
  readonly station?: StationInformation;
}

/**
 * Current weather values keyed by parameter name. Which parameters are
 * present depends on the sources available at the location. Units are those
 * of the forecast parameters with the same name (see `StandardForecastEntry`).
 */
export interface CurrentWeatherData {
  /** Air temperature 2 m above ground. Unit: °C · °F. */
  readonly temp?: CurrentValue<number>;
  /** Dew point. Unit: °C · °F. */
  readonly dewpoint?: CurrentValue<number>;
  /** Air pressure at mean sea level. Unit: hPa. */
  readonly pressureMsl?: CurrentValue<number>;
  /** Relative humidity. Unit: %. */
  readonly humidityRelative?: CurrentValue<number>;
  /** Average wind speed. Unit: **m/s** (metric) · mph (imperial). */
  readonly windSpeed?: CurrentValue<number>;
  /** Direction the wind blows from, in degrees. */
  readonly windDirection?: CurrentValue<number>;
  /** Wind gust speed. Unit: **m/s** (metric) · mph (imperial). */
  readonly windGust?: CurrentValue<number>;
  /** Effective cloud coverage. Unit: %. */
  readonly cloudCoverage?: CurrentValue<number>;
  /** Sunshine duration. Unit: h. */
  readonly sunHours?: CurrentValue<number>;
  /** Precipitation. Unit: mm · inch. */
  readonly precCurrent?: CurrentValue<number>;
  /** Snow amount as water equivalent (not snow depth). Unit: mm WE · inch WE. */
  readonly snowAmount?: CurrentValue<number>;
  /** Snow depth. Unit: m · inch. */
  readonly snowHeight?: CurrentValue<number>;
  /** Whether it is daytime. */
  readonly isDay?: CurrentValue<boolean>;
  /** WMO present weather code (table 4677). */
  readonly wmoCode?: CurrentValue<number>;
  readonly weatherSymbol?: CurrentValue<WeatherSymbol>;
  readonly [name: string]: CurrentValue | undefined;
}

/** Response of `client.current()`. */
export interface CurrentWeather<U extends UnitSystem = UnitSystem> {
  /** Latitude used. */
  readonly lat: number;
  /** Longitude used. */
  readonly lon: number;
  /** Altitude of the location. Unit: m (metric) · ft (imperial). */
  readonly alt?: number | null;
  /** System of units of all values in this response. */
  readonly systemOfUnits: U;
  readonly data: CurrentWeatherData;
}
