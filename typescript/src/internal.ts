import { InvalidResponseError } from "./errors.js";
import type { RequestOptions } from "./http.js";
import type { Coordinates, LatLon, UnitSystem } from "./types/common.js";

/** @internal */
export type Json = Record<string, unknown>;

/** Options accepted by every method. */
export type CallOptions = RequestOptions;

/**
 * Pass `{ raw: true }` to get the response exactly as the API sent it, typed
 * after the OpenAPI spec, without normalization.
 */
export interface RawOption {
  readonly raw: true;
}

/** The default: normalized responses. */
export interface NormalizedOption {
  /** `true` returns the unmodified API response. Default: `false`. */
  readonly raw?: false | undefined;
}

/** Implementation-side view of {@link RawOption} / {@link NormalizedOption}. @internal */
export type MaybeRaw = { readonly raw?: boolean | undefined };

/** Options of methods whose response depends on the system of units. */
export interface UnitOptions<V extends UnitSystem> extends RequestOptions {
  /** Overrides the client's `units` for this call. */
  readonly units?: V;
}

/**
 * Throws a `RangeError` unless `location` holds valid WGS 84 coordinates, and a
 * `TypeError` if it has both `lon` and `lng` with different values. @internal
 */
export function validCoordinates(location: Coordinates): LatLon {
  const { lat, lon, lng } = (location ?? {}) as { lat?: unknown; lon?: unknown; lng?: unknown };
  if (lon !== undefined && lng !== undefined && lon !== lng) {
    throw new TypeError(`location has both lon (${String(lon)}) and lng (${String(lng)})`);
  }
  const longitude = lon ?? lng;
  if (typeof lat !== "number" || !Number.isFinite(lat) || lat < -90 || lat > 90) {
    throw new RangeError(`lat must be a number between -90 and 90, got ${String(lat)}`);
  }
  if (
    typeof longitude !== "number" ||
    !Number.isFinite(longitude) ||
    longitude < -180 ||
    longitude > 180
  ) {
    throw new RangeError(`lon must be a number between -180 and 180, got ${String(longitude)}`);
  }
  return { lat, lon: longitude };
}

/** Path segment `/{lat}/{lon}` of a validated location. @internal */
export function coordinatesPath(location: Coordinates): string {
  const { lat, lon } = validCoordinates(location);
  return `/${lat}/${lon}`;
}

/** Encodes a path segment and rejects empty values. @internal */
export function segment(value: string | number, name: string): string {
  const text = String(value).trim();
  if (text === "") throw new TypeError(`${name} must not be empty`);
  return encodeURIComponent(text);
}

/** Throws unless one of `allowed` was given. @internal */
export function oneOf<T extends string>(value: T, allowed: readonly T[], name: string): T {
  if (!allowed.includes(value)) {
    throw new TypeError(`${name} must be one of ${allowed.join(", ")}, got ${String(value)}`);
  }
  return value;
}

/** Ensures the API answered with a JSON object. @internal */
export function expectObject(value: unknown, what: string): Json {
  if (typeof value !== "object" || value === null || Array.isArray(value)) {
    throw new InvalidResponseError(`Unexpected ${what} response: expected a JSON object`);
  }
  return value as Json;
}

/** Ensures the API answered with a JSON array or object map. @internal */
export function expectCollection(value: unknown, what: string): unknown {
  if (typeof value !== "object" || value === null) {
    throw new InvalidResponseError(`Unexpected ${what} response: expected a JSON array`);
  }
  return value;
}

/** Picks `signal` and `timeout` from call options. @internal */
export function requestOptions(options: RequestOptions | undefined): RequestOptions {
  return { signal: options?.signal, timeout: options?.timeout };
}
