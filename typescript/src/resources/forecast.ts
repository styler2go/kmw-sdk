import type { HttpClient } from "../http.js";
import {
  coordinatesPath,
  expectObject,
  type Json,
  type MaybeRaw,
  type NormalizedOption,
  oneOf,
  type RawOption,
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
import type {
  RawAdvancedForecast,
  RawStandardForecast,
  RawThreeDayForecast,
  RawTrend14Days,
} from "../types/raw.js";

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

type Options = UnitOptions<UnitSystem> & MaybeRaw;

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
  standard<V extends UnitSystem = U>(
    location: Coordinates,
    timeSteps: ForecastTimeSteps,
    options?: UnitOptions<V> & NormalizedOption,
  ): Promise<StandardForecast<V>>;
  /** Standard parameter package, exactly as the API sent it. */
  standard<V extends UnitSystem = U>(
    location: Coordinates,
    timeSteps: ForecastTimeSteps,
    options: UnitOptions<V> & RawOption,
  ): Promise<RawStandardForecast>;
  async standard(
    location: Coordinates,
    timeSteps: ForecastTimeSteps,
    options?: Options,
  ): Promise<unknown> {
    return this.#series(location, "standard", timeSteps, options);
  }

  /**
   * Advanced parameter package: everything from `standard()` plus min/max
   * temperatures, cloud layers, global radiation, precipitation and snow sums,
   * WMO code and weather symbol.
   */
  advanced<V extends UnitSystem = U>(
    location: Coordinates,
    timeSteps: ForecastTimeSteps,
    options?: UnitOptions<V> & NormalizedOption,
  ): Promise<AdvancedForecast<V>>;
  /** Advanced parameter package, exactly as the API sent it. */
  advanced<V extends UnitSystem = U>(
    location: Coordinates,
    timeSteps: ForecastTimeSteps,
    options: UnitOptions<V> & RawOption,
  ): Promise<RawAdvancedForecast>;
  async advanced(
    location: Coordinates,
    timeSteps: ForecastTimeSteps,
    options?: Options,
  ): Promise<unknown> {
    return this.#series(location, "advanced", timeSteps, options);
  }

  /** Daily summaries for three days, each split into night, morning, afternoon and evening. */
  threeDay<V extends UnitSystem = U>(
    location: Coordinates,
    options?: ThreeDayOptions<V> & NormalizedOption,
  ): Promise<ThreeDayForecast<V>>;
  /** Three-day forecast, exactly as the API sent it. */
  threeDay<V extends UnitSystem = U>(
    location: Coordinates,
    options: ThreeDayOptions<V> & RawOption,
  ): Promise<RawThreeDayForecast>;
  async threeDay(
    location: Coordinates,
    options?: ThreeDayOptions<UnitSystem> & MaybeRaw,
  ): Promise<unknown> {
    const units = options?.units ?? this.#units;
    const body = await this.#http.get({
      path: `/forecast${coordinatesPath(location)}/3day`,
      query: { units, minDays: options?.minDays, model: options?.model },
      accept: "application/vnd.kmw.v2+json",
      ...requestOptions(options),
    });
    if (options?.raw) return body;
    const raw = expectObject(body, "3-day forecast");
    const data = toArray<Json>(raw.data).map((day) => ({
      ...withRisks(day),
      timeOfDay: toArray<Json>(day.timeOfDay).map(withRisks),
    }));
    return {
      ...raw,
      systemOfUnits: raw.systemOfUnits ?? units,
      data: data as unknown as DailyForecast[],
    };
  }

  /** Daily trend for 14 days, with the range across forecast models. */
  trend14Days<V extends UnitSystem = U>(
    location: Coordinates,
    options?: UnitOptions<V> & NormalizedOption,
  ): Promise<Trend14Days<V>>;
  /** 14-day trend, exactly as the API sent it. */
  trend14Days<V extends UnitSystem = U>(
    location: Coordinates,
    options: UnitOptions<V> & RawOption,
  ): Promise<RawTrend14Days>;
  async trend14Days(location: Coordinates, options?: Options): Promise<unknown> {
    const units = options?.units ?? this.#units;
    const body = await this.#http.get({
      path: `/forecast${coordinatesPath(location)}/trend14days`,
      query: { units },
      ...requestOptions(options),
    });
    if (options?.raw) return body;
    const raw = expectObject(body, "14-day trend");
    return {
      ...raw,
      systemOfUnits: raw.systemOfUnits ?? units,
      data: toArray<Json>(raw.data).map(withRisks) as unknown as TrendDay[],
    };
  }

  async #series(
    location: Coordinates,
    kind: "standard" | "advanced",
    timeSteps: ForecastTimeSteps,
    options: Options | undefined,
  ): Promise<unknown> {
    const units = options?.units ?? this.#units;
    const path = `/forecast${coordinatesPath(location)}/${kind}/${oneOf(timeSteps, TIME_STEPS, "timeSteps")}`;
    const body = await this.#http.get({ path, query: { units }, ...requestOptions(options) });
    if (options?.raw) return body;
    const raw = expectObject(body, `${kind} forecast`);
    return { ...raw, systemOfUnits: raw.systemOfUnits ?? units, data: toArray(raw.data) };
  }
}
