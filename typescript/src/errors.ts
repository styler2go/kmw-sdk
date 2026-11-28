import type { RateLimitInfo } from "./rate-limit.js";

/**
 * Base class of every error thrown by this SDK.
 *
 * Aborts triggered by your own `AbortSignal` are not wrapped: the signal's
 * reason is re-thrown unchanged, exactly like `fetch` does.
 */
export class KachelmannError extends Error {
  override name = "KachelmannError";
}

/** Problem details as returned by the API in error responses. */
export interface ApiProblem {
  readonly type?: string;
  readonly title?: string;
  readonly status?: number;
  readonly detail?: string;
}

export interface ApiErrorInit {
  readonly status: number;
  readonly method: string;
  /** Request URL. The API key is sent as a header and never appears here. */
  readonly url: string;
  readonly body: unknown;
  readonly rateLimit?: RateLimitInfo | undefined;
}

const isProblem = (body: unknown): body is ApiProblem =>
  typeof body === "object" && body !== null && ("title" in body || "detail" in body);

/** The API answered with a non-2xx status code. */
export class ApiError extends KachelmannError {
  override name = "ApiError";
  /** HTTP status code. */
  readonly status: number;
  readonly method: string;
  /** Request URL (without credentials). */
  readonly url: string;
  /** Parsed problem details, if the response body contained any. */
  readonly problem: ApiProblem | undefined;
  /** Raw response body (parsed JSON, or text). */
  readonly body: unknown;
  /** Rate-limit headers of the failed response, if present. */
  readonly rateLimit: RateLimitInfo | undefined;

  /**
   * @param init - Status, request and response body.
   * @param hint - Extra explanation appended to the message.
   */
  constructor(init: ApiErrorInit, hint?: string) {
    const problem = isProblem(init.body) ? init.body : undefined;
    const reason = [problem?.title, problem?.detail].filter(Boolean).join(": ");
    super(
      `${init.method} ${init.url} failed with HTTP ${init.status}${reason ? ` (${reason})` : ""}${hint ? `. ${hint}` : ""}`,
    );
    this.status = init.status;
    this.method = init.method;
    this.url = init.url;
    this.problem = problem;
    this.body = init.body;
    this.rateLimit = init.rateLimit;
  }
}

/** HTTP 400: a parameter is invalid or out of bounds. */
export class BadRequestError extends ApiError {
  override name = "BadRequestError";
}

/** HTTP 401: the API key is missing or wrong. */
export class AuthenticationError extends ApiError {
  override name = "AuthenticationError";
}

/**
 * Appended to the message of every {@link PermissionDeniedError}.
 * @internal
 */
export const PERMISSION_DENIED_HINT =
  'Your API key does not cover this request. Keys of some plans (e.g. Hobby, Smart-Home) only work for the API locations set under "Manage API locations" at https://accounts.meteologix.com/subscriptions. Other causes: an endpoint or station outside your plan, or a station search radius above 25 km.';

/**
 * HTTP 403: your subscription does not cover this resource. Typical causes:
 * a location or station outside the API locations set in the account portal
 * (Hobby plans allow two), an endpoint your plan lacks, or a station search
 * radius above 25 km. `problem` contains the API's explanation; `message`
 * contains it too, followed by a hint about these causes.
 */
export class PermissionDeniedError extends ApiError {
  override name = "PermissionDeniedError";
  constructor(init: ApiErrorInit) {
    super(init, PERMISSION_DENIED_HINT);
  }
}

/** HTTP 404: the resource does not exist (e.g. an unknown weather symbol). */
export class NotFoundError extends ApiError {
  override name = "NotFoundError";
}

/** HTTP 429: the per-minute or per-day request limit was exceeded. */
export class RateLimitError extends ApiError {
  override name = "RateLimitError";
  /** When requests are allowed again (from `x-ratelimit-retry-after`), if known. */
  get retryAfter(): Date | undefined {
    return this.rateLimit?.retryAfter;
  }
}

/** HTTP 5xx: the API had an internal problem. */
export class ServerError extends ApiError {
  override name = "ServerError";
}

/** The request did not complete within the configured timeout. */
export class RequestTimeoutError extends KachelmannError {
  override name = "RequestTimeoutError";
  readonly timeout: number;
  constructor(timeout: number, options?: ErrorOptions) {
    super(`Request timed out after ${timeout} ms`, options);
    this.timeout = timeout;
  }
}

/** The request failed before a response arrived (DNS, TCP, TLS, ...). See `cause`. */
export class ConnectionError extends KachelmannError {
  override name = "ConnectionError";
}

/**
 * A request needs an API key, but none was configured (neither `apiKey`,
 * `KACHELMANN_API_KEY` nor enterprise `auth`). Thrown before any network
 * traffic.
 */
export class MissingApiKeyError extends KachelmannError {
  override name = "MissingApiKeyError";
  constructor(options?: ErrorOptions) {
    super(
      "No API key configured. Pass `apiKey` to `new Kachelmann()` or set the KACHELMANN_API_KEY environment variable.",
      options,
    );
  }
}

/** The API answered with 2xx, but the body could not be parsed or has an unexpected shape. */
export class InvalidResponseError extends KachelmannError {
  override name = "InvalidResponseError";
}

/** Maps an HTTP status code to the most specific error class. */
export function createApiError(init: ApiErrorInit): ApiError {
  switch (init.status) {
    case 400:
      return new BadRequestError(init);
    case 401:
      return new AuthenticationError(init);
    case 403:
      return new PermissionDeniedError(init);
    case 404:
      return new NotFoundError(init);
    case 429:
      return new RateLimitError(init);
    default:
      return init.status >= 500 ? new ServerError(init) : new ApiError(init);
  }
}
