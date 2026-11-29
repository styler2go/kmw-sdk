import type { HttpClient } from "../http.js";
import {
  type CallOptions,
  coordinatesPath,
  expectCollection,
  expectObject,
  type Json,
  type MaybeRaw,
  type NormalizedOption,
  oneOf,
  type RawOption,
  requestOptions,
  segment,
} from "../internal.js";
import { toArray, toNumberOrNull, toRecordByName } from "../normalize.js";
import type { Coordinates } from "../types/common.js";
import type { RawObservations, RawStationLatest, RawStationSearch } from "../types/raw.js";
import type {
  LatestObservationValue,
  ObservationsFor,
  ObservationTimeSteps,
  StationHeader,
  StationInformation,
  StationLatest,
  Threshold,
} from "../types/stations.js";

const TIME_STEPS: readonly ObservationTimeSteps[] = ["10min", "1h", "1d"];

/**
 * Largest `radius` (km) of `stations.search()` that the API accepted in tests.
 * Larger radii are answered with HTTP 403 (`PermissionDeniedError`). The spec
 * does not state this limit and it may depend on the plan, so the SDK does not
 * enforce it; compare against this constant to avoid the 403.
 */
export const STATION_SEARCH_MAX_RADIUS_KM = 25;

/** Options of `stations.search()`. */
export interface StationSearchOptions extends CallOptions {
  /**
   * Search radius around the location. Unit: km. The API answers HTTP 403
   * (`PermissionDeniedError`) above **25 km** ({@link STATION_SEARCH_MAX_RADIUS_KM});
   * this limit is not in the spec.
   */
  readonly radius?: number;
}

/** Options of `stations.observations()`. */
export interface ObservationOptions extends CallOptions {
  /**
   * Count how many values exceed a threshold, per parameter. Results appear
   * in each entry's `thresholds`, keyed by parameter name.
   * @example { temp: 25, prec: 0.1 }
   */
  readonly threshold?: Readonly<Record<string, number>>;
}

/** Station coordinates may arrive as strings. @internal */
export const normalizeStation = (raw: Json): StationInformation =>
  ({
    ...raw,
    lat: toNumberOrNull(raw.lat) ?? raw.lat,
    lon: toNumberOrNull(raw.lon) ?? raw.lon,
  }) as unknown as StationInformation;

const header = (raw: Json): StationHeader => ({
  ...(raw as unknown as StationHeader),
  lat: toNumberOrNull(raw.lat),
  lon: toNumberOrNull(raw.lon),
  ele: toNumberOrNull(raw.ele),
});

const observation = (raw: Json): Json => {
  const entry: Json = { ...raw, thresholds: toRecordByName<Threshold>(raw.thresholds) };
  if ("snowHeight" in raw) entry.snowHeight = toNumberOrNull(raw.snowHeight);
  return entry;
};

/** Weather station endpoints. Access via `client.stations`. */
export class StationsResource {
  readonly #http: HttpClient;

  /** @internal */
  constructor(http: HttpClient) {
    this.#http = http;
  }

  /**
   * Stations near a location, closest first.
   * @example
   * const stations = await client.stations.search({ lat: 50.1, lon: 8.7 }, { radius: 20 });
   */
  search(
    location: Coordinates,
    options?: StationSearchOptions & NormalizedOption,
  ): Promise<StationInformation[]>;
  /** Nearby stations, exactly as the API sent them. */
  search(
    location: Coordinates,
    options: StationSearchOptions & RawOption,
  ): Promise<RawStationSearch>;
  async search(location: Coordinates, options?: StationSearchOptions & MaybeRaw): Promise<unknown> {
    const body = await this.#http.get({
      path: `/station/search${coordinatesPath(location)}`,
      query: { radius: options?.radius },
      ...requestOptions(options),
    });
    if (options?.raw) return body;
    return toArray<Json>(expectCollection(body, "station search")).map(normalizeStation);
  }

  /**
   * Latest measured value of every parameter of a station. Always metric,
   * wind speeds in **knots**.
   */
  latest(stationId: string, options?: CallOptions & NormalizedOption): Promise<StationLatest>;
  /** Latest station values, exactly as the API sent them. */
  latest(stationId: string, options: CallOptions & RawOption): Promise<RawStationLatest>;
  async latest(stationId: string, options?: CallOptions & MaybeRaw): Promise<unknown> {
    const body = await this.#http.get({
      path: `/station/${segment(stationId, "stationId")}/observations/latest`,
      ...requestOptions(options),
    });
    if (options?.raw) return body;
    const raw = expectObject(body, "latest observations");
    return {
      ...header(raw),
      data: toRecordByName<LatestObservationValue>(raw.data),
    };
  }

  /**
   * Observation history of a station. Always metric, wind speeds in **knots**.
   *
   * - `"10min"`: raw observations of the last 6 hours
   * - `"1h"`: hourly aggregates of the last 24 hours
   * - `"1d"`: daily aggregates of the last 7 days
   *
   * Throws `PermissionDeniedError` (HTTP 403) if your plan does not cover the station.
   * @example
   * const { data } = await client.stations.observations("106350", "1h", { threshold: { temp: 0 } });
   */
  observations<T extends ObservationTimeSteps>(
    stationId: string,
    timeSteps: T,
    options?: ObservationOptions & NormalizedOption,
  ): Promise<ObservationsFor<T>>;
  /** Observation history, exactly as the API sent it. */
  observations(
    stationId: string,
    timeSteps: ObservationTimeSteps,
    options: ObservationOptions & RawOption,
  ): Promise<RawObservations>;
  async observations(
    stationId: string,
    timeSteps: ObservationTimeSteps,
    options?: ObservationOptions & MaybeRaw,
  ): Promise<unknown> {
    const body = await this.#http.get({
      path: `/station/${segment(stationId, "stationId")}/observations/${oneOf<ObservationTimeSteps>(timeSteps, TIME_STEPS, "timeSteps")}`,
      query: { threshold: options?.threshold },
      ...requestOptions(options),
    });
    if (options?.raw) return body;
    const raw = expectObject(body, "observations");
    return {
      ...header(raw),
      data: toArray<Json>(raw.data).map(observation),
    };
  }
}
