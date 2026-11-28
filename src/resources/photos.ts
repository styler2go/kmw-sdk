import { InvalidResponseError } from "../errors.js";
import type { HttpClient } from "../http.js";
import { type CallOptions, expectObject, type Json, requestOptions, segment } from "../internal.js";
import { toArray } from "../normalize.js";
import type { DateString, UnitSystem } from "../types/common.js";
import type { PhotoWindUnit, WeatherPhoto } from "../types/photos.js";

const BASE = "/community/weatherphotos";

/** Options of `photos.list()`. */
export interface PhotoListOptions extends CallOptions {
  /** First day (inclusive), `YYYY-MM-DD` or a `Date` (its UTC date is used). */
  readonly from: DateString | Date;
  /** Last day (inclusive), `YYYY-MM-DD` or a `Date` (its UTC date is used). */
  readonly to: DateString | Date;
  /** Wind unit of the attached weather data. */
  readonly windUnit?: PhotoWindUnit;
  /** Length units of the attached weather data. */
  readonly units?: UnitSystem;
}

const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

const toDateString = (value: DateString | Date, name: string): string => {
  if (value instanceof Date) {
    if (Number.isNaN(value.getTime())) throw new RangeError(`${name} is an invalid Date`);
    return value.toISOString().slice(0, 10);
  }
  if (typeof value !== "string" || !DATE_PATTERN.test(value)) {
    throw new RangeError(`${name} must be a YYYY-MM-DD string or a Date`);
  }
  return value;
};

const expectSuccess = (value: unknown, what: string): Json => {
  const raw = expectObject(value, what);
  if (raw.status !== "success") {
    throw new InvalidResponseError(`Unexpected ${what} response: status ${String(raw.status)}`);
  }
  return raw;
};

/**
 * **Experimental.** Read-only access to the community weather photos of
 * kachelmannwetter.com. Access via `client.photos`.
 *
 * These endpoints are **not part of the documented v02 API** and may change
 * at any time. They are public: no API key is sent. Liking, uploading and
 * view counting need a user account and are not supported.
 *
 * Photos are licensed to Kachelmann GmbH and contain personal data (uploader
 * names, locations): respect copyright and data protection law.
 *
 * @experimental
 */
export class PhotosResource {
  readonly #http: HttpClient;

  /** @internal */
  constructor(http: HttpClient) {
    this.#http = http;
  }

  /** Number of photos per day, keyed by `YYYY-MM-DD`. */
  async counts(options?: CallOptions): Promise<Record<DateString, number>> {
    const raw = expectSuccess(
      await this.#http.get({ path: `${BASE}/counts`, auth: "none", ...requestOptions(options) }),
      "photo counts",
    );
    return expectObject(raw.counts, "photo counts") as Record<DateString, number>;
  }

  /** Photos taken between two days. */
  async list(options: PhotoListOptions): Promise<WeatherPhoto[]> {
    const lengthUnit =
      options.units === undefined ? undefined : options.units === "imperial" ? "anglo" : "metrisch";
    const raw = expectObject(
      await this.#http.get({
        path: `${BASE}/list`,
        query: {
          startDate: toDateString(options.from, "from"),
          endDate: toDateString(options.to, "to"),
          format: "geojson",
          windUnit: options.windUnit,
          lengthUnit,
        },
        auth: "none",
        ...requestOptions(options),
      }),
      "photo list",
    );
    return toArray<Json>(raw.features)
      .map((feature) => feature?.properties)
      .filter((props): props is Json => typeof props === "object" && props !== null)
      .map((props) => props as unknown as WeatherPhoto);
  }

  /** A single photo. Throws `NotFoundError` if it does not exist. */
  async get(id: string, options?: CallOptions): Promise<WeatherPhoto> {
    const raw = expectSuccess(
      await this.#http.get({
        path: `${BASE}/${segment(id, "id")}`,
        auth: "none",
        ...requestOptions(options),
      }),
      "photo",
    );
    return expectObject(raw.photo, "photo") as unknown as WeatherPhoto;
  }
}
