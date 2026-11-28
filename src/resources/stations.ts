import type { HttpClient } from "../http.js";
import {
  type CallOptions,
  coordinatesPath,
  expectCollection,
  expectObject,
  type Json,
  oneOf,
  requestOptions,
  segment,
} from "../internal.js";
import { toArray, toNumberOrNull, toRecordByName } from "../normalize.js";
import type { Coordinates } from "../types/common.js";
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

/** Options of `stations.search()`. */
export interface StationSearchOptions extends CallOptions {
  /** Search radius around the location. Unit: km. */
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

const station = (raw: Json): StationInformation =>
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
  async search(
    location: Coordinates,
    options?: StationSearchOptions,
  ): Promise<StationInformation[]> {
    const raw = expectCollection(
      await this.#http.get({
        path: `/station/search${coordinatesPath(location)}`,
        query: { radius: options?.radius },
        ...requestOptions(options),
      }),
      "station search",
    );
    return toArray<Json>(raw).map(station);
  }

  /**
   * Latest measured value of every parameter of a station. Always metric,
   * wind speeds in **knots**.
   */
  async latest(stationId: string, options?: CallOptions): Promise<StationLatest> {
    const raw = expectObject(
      await this.#http.get({
        path: `/station/${segment(stationId, "stationId")}/observations/latest`,
        ...requestOptions(options),
      }),
      "latest observations",
    );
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
  async observations<T extends ObservationTimeSteps>(
    stationId: string,
    timeSteps: T,
    options?: ObservationOptions,
  ): Promise<ObservationsFor<T>> {
    const raw = expectObject(
      await this.#http.get({
        path: `/station/${segment(stationId, "stationId")}/observations/${oneOf<ObservationTimeSteps>(timeSteps, TIME_STEPS, "timeSteps")}`,
        query: { threshold: options?.threshold },
        ...requestOptions(options),
      }),
      "observations",
    );
    return {
      ...header(raw),
      data: toArray<Json>(raw.data).map(observation),
    } as unknown as ObservationsFor<T>;
  }
}
