/**
 * Rate-limit state as reported by the API in its response headers.
 *
 * The Hobby plan allows 120 requests per minute and 700 requests per day;
 * Business Starter allows 250 requests per minute.
 */
export interface RateLimitInfo {
  /** Value of `x-ratelimit-limit`: the request quota of the current window. */
  readonly limit?: number;
  /** Value of `x-ratelimit-remaining`: requests left in the current window. */
  readonly remaining?: number;
  /** Value of `x-ratelimit-retry-after`: when requests are allowed again after hitting the limit. */
  readonly retryAfter?: Date;
}

const toInt = (value: string | null): number | undefined => {
  if (value === null || value.trim() === "") return undefined;
  const n = Number(value);
  return Number.isFinite(n) ? n : undefined;
};

const toDate = (value: string | null): Date | undefined => {
  if (value === null || value.trim() === "") return undefined;
  // The API sends an ISO 8601 timestamp; tolerate a plain number of seconds as well.
  const seconds = Number(value);
  const date = Number.isFinite(seconds) ? new Date(Date.now() + seconds * 1000) : new Date(value);
  return Number.isNaN(date.getTime()) ? undefined : date;
};

/** Reads the `x-ratelimit-*` headers. Returns `undefined` if none of them is present. */
export function parseRateLimit(headers: Headers): RateLimitInfo | undefined {
  const limit = toInt(headers.get("x-ratelimit-limit"));
  const remaining = toInt(headers.get("x-ratelimit-remaining"));
  const retryAfter = toDate(headers.get("x-ratelimit-retry-after"));
  if (limit === undefined && remaining === undefined && retryAfter === undefined) return undefined;
  return {
    ...(limit !== undefined && { limit }),
    ...(remaining !== undefined && { remaining }),
    ...(retryAfter !== undefined && { retryAfter }),
  };
}
