import type { Kachelmann } from "./client.js";
import {
  type CallOptions,
  type MaybeRaw,
  type NormalizedOption,
  type RawOption,
  type UnitOptions,
  validCoordinates,
} from "./internal.js";
import type { ThreeDayOptions } from "./resources/forecast.js";
import type { StationSearchOptions } from "./resources/stations.js";
import type { Coordinates, LatLon, UnitSystem } from "./types/common.js";
import type { CurrentWeather } from "./types/current.js";
import type {
  AdvancedForecast,
  ForecastTimeSteps,
  StandardForecast,
  ThreeDayForecast,
  Trend14Days,
} from "./types/forecast.js";
import type {
  RawAdvancedForecast,
  RawAstronomy,
  RawCurrentWeather,
  RawStandardForecast,
  RawStationSearch,
  RawThreeDayForecast,
  RawTrend14Days,
} from "./types/raw.js";
import type { StationInformation } from "./types/stations.js";
import type { Astronomy } from "./types/tools.js";

/** `client.forecast` with the location already set. */
export interface LocationForecast<U extends UnitSystem = UnitSystem> {
  /** See {@link ForecastResource.standard}. */
  standard<V extends UnitSystem = U>(
    timeSteps: ForecastTimeSteps,
    options?: UnitOptions<V> & NormalizedOption,
  ): Promise<StandardForecast<V>>;
  standard<V extends UnitSystem = U>(
    timeSteps: ForecastTimeSteps,
    options: UnitOptions<V> & RawOption,
  ): Promise<RawStandardForecast>;
  /** See {@link ForecastResource.advanced}. */
  advanced<V extends UnitSystem = U>(
    timeSteps: ForecastTimeSteps,
    options?: UnitOptions<V> & NormalizedOption,
  ): Promise<AdvancedForecast<V>>;
  advanced<V extends UnitSystem = U>(
    timeSteps: ForecastTimeSteps,
    options: UnitOptions<V> & RawOption,
  ): Promise<RawAdvancedForecast>;
  /** See {@link ForecastResource.threeDay}. */
  threeDay<V extends UnitSystem = U>(
    options?: ThreeDayOptions<V> & NormalizedOption,
  ): Promise<ThreeDayForecast<V>>;
  threeDay<V extends UnitSystem = U>(
    options: ThreeDayOptions<V> & RawOption,
  ): Promise<RawThreeDayForecast>;
  /** See {@link ForecastResource.trend14Days}. */
  trend14Days<V extends UnitSystem = U>(
    options?: UnitOptions<V> & NormalizedOption,
  ): Promise<Trend14Days<V>>;
  trend14Days<V extends UnitSystem = U>(
    options: UnitOptions<V> & RawOption,
  ): Promise<RawTrend14Days>;
}

/** `client.stations` with the location already set. */
export interface LocationStations {
  /** See {@link StationsResource.search}. */
  search(options?: StationSearchOptions & NormalizedOption): Promise<StationInformation[]>;
  search(options: StationSearchOptions & RawOption): Promise<RawStationSearch>;
}

/** `client.tools` with the location already set. */
export interface LocationTools {
  /** See {@link ToolsResource.astronomy}. */
  astronomy(options?: CallOptions & NormalizedOption): Promise<Astronomy>;
  astronomy(options: CallOptions & RawOption): Promise<RawAstronomy>;
}

/** `client.current` with the location already set. */
export interface LocationCurrent<U extends UnitSystem = UnitSystem> {
  <V extends UnitSystem = U>(
    options?: UnitOptions<V> & NormalizedOption,
  ): Promise<CurrentWeather<V>>;
  <V extends UnitSystem = U>(options: UnitOptions<V> & RawOption): Promise<RawCurrentWeather>;
}

/**
 * Every location-based endpoint for one fixed location. Created by
 * {@link Kachelmann.location}; the methods mirror the client's methods
 * without the location argument and send the same requests.
 *
 * @example
 * const berlin = client.location({ lat: 52.52, lon: 13.41 });
 * const current = await berlin.current();
 * const forecast = await berlin.forecast.threeDay();
 */
export interface LocationClient<U extends UnitSystem = "metric"> {
  /** The location, validated, with the longitude as `lon`. */
  readonly coordinates: Readonly<LatLon>;
  /** See {@link Kachelmann.current}. */
  readonly current: LocationCurrent<U>;
  readonly forecast: LocationForecast<U>;
  readonly stations: LocationStations;
  readonly tools: LocationTools;
}

type Options = UnitOptions<UnitSystem> & MaybeRaw;

/** @internal Binds the location argument of the client's methods. */
export function createLocationClient<U extends UnitSystem>(
  client: Kachelmann<U>,
  location: Coordinates,
): LocationClient<U> {
  const at = Object.freeze(validCoordinates(location));
  // `as never` passes options through to the overloaded methods unchanged;
  // the public interfaces above carry the types.
  return Object.freeze({
    coordinates: at,
    current: ((options?: Options) => client.current(at, options as never)) as LocationCurrent<U>,
    forecast: Object.freeze({
      standard: (steps: ForecastTimeSteps, options?: Options) =>
        client.forecast.standard(at, steps, options as never),
      advanced: (steps: ForecastTimeSteps, options?: Options) =>
        client.forecast.advanced(at, steps, options as never),
      threeDay: (options?: Options) => client.forecast.threeDay(at, options as never),
      trend14Days: (options?: Options) => client.forecast.trend14Days(at, options as never),
    }) as LocationForecast<U>,
    stations: Object.freeze({
      search: (options?: MaybeRaw) => client.stations.search(at, options as never),
    }) as LocationStations,
    tools: Object.freeze({
      astronomy: (options?: MaybeRaw) => client.tools.astronomy(at, options as never),
    }) as LocationTools,
  });
}
