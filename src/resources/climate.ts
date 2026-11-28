import type { HttpClient } from "../http.js";
import {
  type CallOptions,
  expectCollection,
  expectObject,
  type Json,
  oneOf,
  requestOptions,
  segment,
} from "../internal.js";
import { toArray } from "../normalize.js";
import type {
  ClimateCity,
  ClimateHeatmap,
  ClimateMapStation,
  ClimateParameter,
  ClimatePeriod,
  ClimateSearchResult,
  ClimateSeason,
  ClimateSpaghetti,
  ClimateStation,
  ClimateStationList,
  ClimateStripes,
  ClimateValueType,
} from "../types/climate.js";

const BASE = "/_frontend";
const PARAMETERS: readonly ClimateParameter[] = ["tlmean", "rrsum", "shsum"];
/** The website allows at most this many compared years. */
const MAX_COMPARED_YEARS = 5;

interface ClimateChartOptions extends CallOptions {
  /** `tlmean` (°C), `rrsum` (mm) or `shsum` (h). */
  readonly param: ClimateParameter;
  /** First year. */
  readonly start?: number;
  /** Last year. */
  readonly end?: number;
  /** Reference period, e.g. `"1961-1990"`. See `station().station.details.references`. */
  readonly reference?: ClimatePeriod;
  /** `absolute` values or the `difference` to the reference period. */
  readonly type?: ClimateValueType;
}

/** Options of `climate.stripes()`. */
export interface ClimateStripesOptions extends ClimateChartOptions {
  /** One stripe per year (`byYear`, default) or per year for one season (`bySeason`). */
  readonly by?: "byYear" | "bySeason";
  /** Season for `by: "bySeason"`. */
  readonly season?: ClimateSeason;
}

/** Options of `climate.heatmap()`. */
export interface ClimateHeatmapOptions extends ClimateChartOptions {
  /** `byYear` (default): all years; `byMonth`: the months of `year`. */
  readonly by?: "byYear" | "byMonth";
  /** Year for `by: "byMonth"`. */
  readonly year?: number;
}

/** Options of `climate.spaghetti()`. */
export interface ClimateSpaghettiOptions extends ClimateChartOptions {
  /** Years to highlight (`selected: true`), at most 5. */
  readonly comparedYears?: readonly number[];
}

/**
 * **Experimental.** Climate time series (warming stripes, heatmaps, daily
 * curves) of long-term stations. Access via `client.climate`.
 *
 * These endpoints are **not part of the documented v02 API**: they power the
 * climate pages of kachelmannwetter.com and may change or disappear at any
 * time. They are called with *your* API key; whether regular API keys are
 * accepted has not been verified. Expect `AuthenticationError` (401) or
 * `PermissionDeniedError` (403) if your plan does not include them.
 *
 * @experimental
 */
export class ClimateResource {
  readonly #http: HttpClient;

  /** @internal */
  constructor(http: HttpClient) {
    this.#http = http;
  }

  /** Climate stations of a country, plus large cities for orientation. */
  async stations(country: string, options?: CallOptions): Promise<ClimateStationList> {
    if (typeof country !== "string" || !/^[A-Za-z]{2}$/.test(country)) {
      throw new TypeError('country must be an ISO 3166-1 alpha-2 code, e.g. "DE"');
    }
    const raw = expectObject(
      await this.#http.get({
        path: `${BASE}/v2/climate/map`,
        query: { country: country.toUpperCase() },
        ...requestOptions(options),
      }),
      "climate stations",
    );
    return {
      stations: toArray<ClimateMapStation>(raw.stations),
      cities: toArray<ClimateCity>(raw.cities),
    };
  }

  /** Finds climate stations by station or place name. */
  async search(query: string, options?: CallOptions): Promise<ClimateSearchResult[]> {
    if (typeof query !== "string" || query.trim() === "") {
      throw new TypeError("query must not be empty");
    }
    const raw = expectCollection(
      await this.#http.get({
        path: `${BASE}/climate/search`,
        query: { query: query.trim() },
        ...requestOptions(options),
      }),
      "climate search",
    );
    return toArray<ClimateSearchResult>(raw);
  }

  /** Station details, supported charts, data availability and records. */
  async station(stationId: string, options?: CallOptions): Promise<ClimateStation> {
    const raw = expectObject(
      await this.#http.get({
        path: `${BASE}/climate/${segment(stationId, "stationId")}`,
        ...requestOptions(options),
      }),
      "climate station",
    );
    return raw as unknown as ClimateStation;
  }

  /** Warming stripes: one value per year (or per season of each year). */
  async stripes(stationId: string, options: ClimateStripesOptions): Promise<ClimateStripes> {
    const by = oneOf(options.by ?? "byYear", ["byYear", "bySeason"], "by");
    const raw = await this.#chart(stationId, `stripes/${by}`, options, { seasons: options.season });
    return {
      ...raw,
      categories: toArray(raw.categories),
      matrix: toArray(raw.matrix),
    } as unknown as ClimateStripes;
  }

  /** Heatmap of monthly, seasonal and yearly values. */
  async heatmap(stationId: string, options: ClimateHeatmapOptions): Promise<ClimateHeatmap> {
    const by = oneOf(options.by ?? "byYear", ["byYear", "byMonth"], "by");
    return (await this.#chart(stationId, `heatmap/${by}`, options, {
      year: options.year,
    })) as unknown as ClimateHeatmap;
  }

  /** Daily values of each year ("spaghetti" chart) plus the reference period. */
  async spaghetti(stationId: string, options: ClimateSpaghettiOptions): Promise<ClimateSpaghetti> {
    const years = options.comparedYears;
    if (years && years.length > MAX_COMPARED_YEARS) {
      throw new RangeError(`comparedYears accepts at most ${MAX_COMPARED_YEARS} years`);
    }
    const raw = await this.#chart(stationId, "spaghetti/daily", options, {
      comparedYear: years ? [...years] : undefined,
    });
    return { ...raw, series: toArray(raw.series) } as unknown as ClimateSpaghetti;
  }

  async #chart(
    stationId: string,
    chart: string,
    options: ClimateChartOptions,
    extra: Record<string, number | string | number[] | undefined>,
  ): Promise<Json> {
    return expectObject(
      await this.#http.get({
        path: `${BASE}/climate/${segment(stationId, "stationId")}/${chart}`,
        query: {
          param: oneOf(options.param, PARAMETERS, "param"),
          start: options.start,
          end: options.end,
          reference: options.reference,
          type: options.type,
          ...extra,
        },
        ...requestOptions(options),
      }),
      `climate ${chart}`,
    );
  }
}
