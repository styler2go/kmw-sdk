import { type EnterpriseAuth, resolveCredentials } from "./auth.js";
import { DEFAULT_BASE_URL, DEFAULT_TIMEOUT, HttpClient, type RetryOptions } from "./http.js";
import {
  coordinatesPath,
  expectObject,
  type Json,
  type MaybeRaw,
  type NormalizedOption,
  type RawOption,
  requestOptions,
  type UnitOptions,
} from "./internal.js";
import { createLocationClient, type LocationClient } from "./location.js";
import { toRecordByName } from "./normalize.js";
import type { RateLimitInfo } from "./rate-limit.js";
import { ClimateResource } from "./resources/climate.js";
import { ForecastResource } from "./resources/forecast.js";
import { PhotosResource } from "./resources/photos.js";
import { normalizeStation, StationsResource } from "./resources/stations.js";
import { ToolsResource } from "./resources/tools.js";
import type { Coordinates, UnitSystem } from "./types/common.js";
import type { CurrentValue, CurrentWeather, CurrentWeatherData } from "./types/current.js";
import type { RawCurrentWeather } from "./types/raw.js";

/**
 * Experimental modules, accessed via `client.experimental`. They use
 * undocumented endpoints, are not covered by semver and may be removed.
 * @experimental
 */
export interface ExperimentalApi {
  /**
   * Climate time series of long-term stations (warming stripes, heatmaps,
   * daily curves). In a live test (November 2026) a regular customer key was
   * rejected with HTTP 403.
   * @experimental
   */
  readonly climate: ClimateResource;
}

/** Options of `new Kachelmann()`. */
export interface KachelmannOptions<U extends UnitSystem = "metric"> {
  /**
   * Your API key. Defaults to the `KACHELMANN_API_KEY` environment variable
   * (where `process.env` exists). Only needed for requests that require it;
   * the photo endpoints work without a key.
   */
  readonly apiKey?: string | undefined;
  /**
   * **Enterprise only.** Basic or Bearer authentication instead of an API key.
   * The API documents both as "currently for internal and enterprise use
   * only": use them only if Meteologix told you to. When set, `apiKey` must be
   * omitted and `KACHELMANN_API_KEY` is ignored. Not verified against the live
   * API by this SDK's tests.
   * @example
   * new Kachelmann({ auth: { type: "bearer", token: "<token from Meteologix>" } });
   */
  readonly auth?: EnterpriseAuth | undefined;
  /** Default system of units for forecasts and current weather. Default: `"metric"`. */
  readonly units?: U;
  /** API base URL. Default: `https://api.kachelmannwetter.com/v02`. */
  readonly baseUrl?: string;
  /** Per-attempt timeout in ms. Default: `10000`. */
  readonly timeout?: number;
  /**
   * Retries for connection errors, timeouts, HTTP 429 and 5xx: a number of
   * retries or detailed options. Default: `0` (disabled), because plans have
   * a daily request limit.
   */
  readonly retry?: number | RetryOptions;
  /** Custom `fetch` implementation, e.g. for testing or proxies. Default: global `fetch`. */
  readonly fetch?: typeof fetch;
  /** Extra headers sent with every request. Credentials cannot be set here. */
  readonly headers?: Readonly<Record<string, string>>;
}

const envApiKey = (): string | undefined => {
  const process = (globalThis as { process?: { env?: Record<string, string | undefined> } })
    .process;
  const key = process?.env?.KACHELMANN_API_KEY;
  return key?.trim() ? key.trim() : undefined;
};

const nonNegative = (value: number | undefined, fallback: number, name: string): number => {
  if (value === undefined) return fallback;
  if (!Number.isFinite(value) || value < 0) {
    throw new RangeError(`${name} must be a non-negative number`);
  }
  return value;
};

const resolveRetry = (retry: number | RetryOptions | undefined): Required<RetryOptions> => {
  const options = typeof retry === "number" ? { retries: retry } : (retry ?? {});
  return {
    retries: Math.floor(nonNegative(options.retries, 0, "retry.retries")),
    minDelay: nonNegative(options.minDelay, 500, "retry.minDelay"),
    maxDelay: nonNegative(options.maxDelay, 10_000, "retry.maxDelay"),
  };
};

/**
 * Client for the Kachelmannwetter API v02.
 *
 * @typeParam U - Default system of units, inferred from `options.units`.
 * @example
 * import { Kachelmann } from "kmw-sdk";
 *
 * const client = new Kachelmann({ apiKey: process.env.KACHELMANN_API_KEY });
 * const forecast = await client.forecast.threeDay({ lat: 50.1, lon: 8.7 });
 */
export class Kachelmann<U extends UnitSystem = "metric"> {
  /** Forecasts: standard/advanced time series, 3-day summary and 14-day trend. */
  readonly forecast: ForecastResource<U>;
  /** Weather stations: search, latest values and observation history. */
  readonly stations: StationsResource;
  /** Astronomy data and weather symbols. */
  readonly tools: ToolsResource;
  /**
   * Endpoints that are known not to work with regular API keys yet. Not
   * covered by semver. See {@link ExperimentalApi}.
   * @experimental
   */
  readonly experimental: ExperimentalApi;
  /**
   * **Experimental**, undocumented: community weather photos (read-only, no key needed).
   * @experimental
   */
  readonly photos: PhotosResource;

  readonly #http: HttpClient;
  readonly #units: U;

  constructor(options: KachelmannOptions<U> = {}) {
    const fetchImpl = options.fetch ?? globalThis.fetch;
    if (typeof fetchImpl !== "function") {
      throw new TypeError("No fetch implementation available. Use Node.js 20+ or pass `fetch`.");
    }
    const units = (options.units ?? "metric") as U;
    if (units !== "metric" && units !== "imperial") {
      throw new TypeError(`units must be "metric" or "imperial", got ${String(units)}`);
    }
    this.#units = units;
    this.#http = new HttpClient({
      credentials: resolveCredentials(options.apiKey, options.auth, envApiKey),
      baseUrl: (options.baseUrl ?? DEFAULT_BASE_URL).replace(/\/+$/, ""),
      timeout: nonNegative(options.timeout, DEFAULT_TIMEOUT, "timeout"),
      retry: resolveRetry(options.retry),
      fetch: (input, init) => fetchImpl(input, init),
      headers: { ...options.headers },
    });
    this.forecast = new ForecastResource(this.#http, units);
    this.stations = new StationsResource(this.#http);
    this.tools = new ToolsResource(this.#http);
    this.experimental = Object.freeze({ climate: new ClimateResource(this.#http) });
    this.photos = new PhotosResource(this.#http);
  }

  /**
   * Rate-limit headers of the most recent response (`x-ratelimit-*`), if the
   * API sent any.
   */
  get rateLimit(): RateLimitInfo | undefined {
    return this.#http.rateLimit;
  }

  /**
   * All location-based endpoints for one fixed location, so it is passed once
   * instead of on every call. Validates the location immediately.
   * @example
   * const berlin = client.location({ lat: 52.52, lon: 13.41 });
   * const { data } = await berlin.current();
   * const days = await berlin.forecast.threeDay();
   */
  location(location: Coordinates): LocationClient<U> {
    return createLocationClient(this, location);
  }

  /**
   * Best available current weather at a location, combining station
   * observations, analysis and forecasts.
   * @example
   * const { data } = await client.current({ lat: 50.1, lon: 8.7 });
   * console.log(data.temp?.value, data.temp?.source);
   */
  current<V extends UnitSystem = U>(
    location: Coordinates,
    options?: UnitOptions<V> & NormalizedOption,
  ): Promise<CurrentWeather<V>>;
  /** Current weather, exactly as the API sent it. */
  current<V extends UnitSystem = U>(
    location: Coordinates,
    options: UnitOptions<V> & RawOption,
  ): Promise<RawCurrentWeather>;
  async current(
    location: Coordinates,
    options?: UnitOptions<UnitSystem> & MaybeRaw,
  ): Promise<unknown> {
    const units = options?.units ?? this.#units;
    const body = await this.#http.get({
      path: `/current${coordinatesPath(location)}`,
      query: { units },
      ...requestOptions(options),
    });
    if (options?.raw) return body;
    const raw = expectObject(body, "current weather");
    const data: Record<string, CurrentValue> = {};
    for (const [name, value] of Object.entries(toRecordByName<CurrentValue & Json>(raw.data))) {
      const normalized: CurrentValue = { ...value, value: value.value ?? null };
      if (value.station && typeof value.station === "object") {
        Object.assign(normalized, { station: normalizeStation(value.station as unknown as Json) });
      }
      data[name] = normalized;
    }
    return {
      ...raw,
      systemOfUnits: raw.systemOfUnits ?? units,
      data: data as CurrentWeatherData,
    };
  }
}
