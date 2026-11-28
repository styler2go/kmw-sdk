import type { HttpClient } from "../http.js";
import {
  coordinatesPath,
  expectObject,
  type Json,
  oneOf,
  requestOptions,
  type UnitOptions,
} from "../internal.js";
import { toArray } from "../normalize.js";
import type { Coordinates, ForecastModel, UnitSystem } from "../types/common.js";
import type {
  AdvancedForecast,
  DailyForecast,
  ForecastTimeSteps,
  StandardForecast,
  ThreeDayForecast,
  Trend14Days,
  TrendDay,
} from "../types/forecast.js";

const TIME_STEPS: readonly ForecastTimeSteps[] = ["1h", "3h", "6h"];

/** Options of `forecast.threeDay()`. */
export interface ThreeDayOptions<V extends UnitSystem> extends UnitOptions<V> {
  /**
   * Only use forecast models that cover at least this many days. Ignored by
   * the API when `model` is set.
   */
  readonly minDays?: number;
  /** Request a specific forecast model. Omit to let the API pick the best one. */
  readonly model?: ForecastModel;
}

const withRisks = <T extends Json>(item: T): T => ({ ...item, risks: toArray(item.risks) });

/** Forecast endpoints. Access via `client.forecast`. */
export class ForecastResource<U extends UnitSystem = UnitSystem> {
  readonly #http: HttpClient;
  readonly #units: U;

  /** @internal */
  constructor(http: HttpClient, units: U) {
    this.#http = http;
    this.#units = units;
  }

  /**
   * Standard parameter package: temperature, wind, precipitation, clouds,
   * sunshine and snow per time step.
   *
   * @param timeSteps `"1h"` (24 h ahead), `"3h"` (120 h) or `"6h"` (240 h).
   * @example
   * const forecast = await client.forecast.standard({ lat: 50.1, lon: 8.7 }, "3h");
   */
  async standard<V extends UnitSystem = U>(
    location: Coordinates,
    timeSteps: ForecastTimeSteps,
    options?: UnitOptions<V>,
  ): Promise<StandardForecast<V>> {
    return this.#series(location, "standard", timeSteps, options) as Promise<StandardForecast<V>>;
  }

  /**
   * Advanced parameter package: everything from `standard()` plus min/max
   * temperatures, cloud layers, global radiation, precipitation and snow sums,
   * WMO code and weather symbol.
   */
  async advanced<V extends UnitSystem = U>(
    location: Coordinates,
    timeSteps: ForecastTimeSteps,
    options?: UnitOptions<V>,
  ): Promise<AdvancedForecast<V>> {
    return this.#series(location, "advanced", timeSteps, options) as Promise<AdvancedForecast<V>>;
  }

  /** Daily summaries for three days, each split into night, morning, afternoon and evening. */
  async threeDay<V extends UnitSystem = U>(
    location: Coordinates,
    options?: ThreeDayOptions<V>,
  ): Promise<ThreeDayForecast<V>> {
    const units = options?.units ?? this.#units;
    const raw = expectObject(
      await this.#http.get({
        path: `/forecast${coordinatesPath(location)}/3day`,
        query: { units, minDays: options?.minDays, model: options?.model },
        accept: "application/vnd.kmw.v2+json",
        ...requestOptions(options),
      }),
      "3-day forecast",
    );
    const data = toArray<Json>(raw.data).map((day) => ({
      ...withRisks(day),
      timeOfDay: toArray<Json>(day.timeOfDay).map(withRisks),
    }));
    return {
      ...raw,
      systemOfUnits: raw.systemOfUnits ?? units,
      data: data as unknown as DailyForecast[],
    } as unknown as ThreeDayForecast<V>;
  }

  /** Daily trend for 14 days, with the range across forecast models. */
  async trend14Days<V extends UnitSystem = U>(
    location: Coordinates,
    options?: UnitOptions<V>,
  ): Promise<Trend14Days<V>> {
    const units = options?.units ?? this.#units;
    const raw = expectObject(
      await this.#http.get({
        path: `/forecast${coordinatesPath(location)}/trend14days`,
        query: { units },
        ...requestOptions(options),
      }),
      "14-day trend",
    );
    return {
      ...raw,
      systemOfUnits: raw.systemOfUnits ?? units,
      data: toArray<Json>(raw.data).map(withRisks) as unknown as TrendDay[],
    } as unknown as Trend14Days<V>;
  }

  async #series(
    location: Coordinates,
    kind: "standard" | "advanced",
    timeSteps: ForecastTimeSteps,
    options: UnitOptions<UnitSystem> | undefined,
  ): Promise<unknown> {
    const units = options?.units ?? this.#units;
    const path = `/forecast${coordinatesPath(location)}/${kind}/${oneOf(timeSteps, TIME_STEPS, "timeSteps")}`;
    const raw = expectObject(
      await this.#http.get({ path, query: { units }, ...requestOptions(options) }),
      `${kind} forecast`,
    );
    return { ...raw, systemOfUnits: raw.systemOfUnits ?? units, data: toArray(raw.data) };
  }
}
