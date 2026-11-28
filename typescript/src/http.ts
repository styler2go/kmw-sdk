import type { Credentials } from "./auth.js";
import {
  type ApiError,
  ConnectionError,
  createApiError,
  InvalidResponseError,
  KachelmannError,
  MissingApiKeyError,
  RateLimitError,
  RequestTimeoutError,
  ServerError,
} from "./errors.js";
import { parseRateLimit, type RateLimitInfo } from "./rate-limit.js";

/** Default API base URL. */
export const DEFAULT_BASE_URL = "https://api.kachelmannwetter.com/v02";
/** Default per-attempt timeout in milliseconds. */
export const DEFAULT_TIMEOUT = 10_000;

/**
 * Retry behaviour for transient failures (connection errors, timeouts,
 * HTTP 429 and 5xx). Retries are **disabled by default** because the Hobby
 * plan has a daily request limit.
 */
export interface RetryOptions {
  /** Number of retries after the first attempt. Default: `0`. */
  readonly retries?: number;
  /** Base delay for exponential backoff in ms. Default: `500`. */
  readonly minDelay?: number;
  /**
   * Upper bound for a single delay in ms. Default: `10_000`. A 429 response
   * whose `x-ratelimit-retry-after` lies further in the future is not retried.
   */
  readonly maxDelay?: number;
}

/**
 * A query parameter value. Arrays and objects are encoded with PHP-style
 * brackets, e.g. `{ threshold: { temp: 0.1 } }` → `threshold[temp]=0.1` and
 * `{ year: [2025, 2026] }` → `year[0]=2025&year[1]=2026`.
 */
export type QueryValue =
  | string
  | number
  | boolean
  | undefined
  | readonly QueryValue[]
  | { readonly [key: string]: QueryValue };

export interface RequestOptions {
  /** Aborts the request. The signal's reason is re-thrown unchanged. */
  readonly signal?: AbortSignal | undefined;
  /** Per-attempt timeout in ms; overrides the client default. */
  readonly timeout?: number | undefined;
}

/**
 * How a request authenticates (API key, or enterprise Basic/Bearer auth):
 * - `"required"`: send the credentials; fail with {@link MissingApiKeyError}
 *   before any network traffic if none are configured.
 * - `"optional"`: send the credentials if some are configured.
 * - `"none"`: never send credentials (endpoints that are public).
 */
export type AuthMode = "required" | "optional" | "none";

export interface InternalRequest extends RequestOptions {
  readonly path: string;
  /** Default: `"required"`. */
  readonly auth?: AuthMode;
  readonly query?: Readonly<Record<string, QueryValue>>;
  readonly accept?: string;
  readonly responseType?: "json" | "text";
}

export interface HttpClientConfig {
  readonly credentials: Credentials | undefined;
  readonly baseUrl: string;
  readonly timeout: number;
  readonly retry: Required<RetryOptions>;
  readonly fetch: typeof fetch;
  readonly headers: Readonly<Record<string, string>>;
}

const sleep = (ms: number, signal: AbortSignal | undefined): Promise<void> =>
  new Promise((resolve, reject) => {
    if (signal?.aborted) return reject(signal.reason);
    const timer = setTimeout(() => {
      signal?.removeEventListener("abort", onAbort);
      resolve();
    }, ms);
    const onAbort = (): void => {
      clearTimeout(timer);
      reject(signal?.reason);
    };
    signal?.addEventListener("abort", onAbort, { once: true });
  });

function appendQuery(params: URLSearchParams, key: string, value: QueryValue): void {
  if (value === undefined) return;
  if (Array.isArray(value)) {
    value.forEach((item: QueryValue, index: number) => {
      appendQuery(params, `${key}[${index}]`, item);
    });
  } else if (typeof value === "object") {
    for (const [k, v] of Object.entries(value)) appendQuery(params, `${key}[${k}]`, v);
  } else {
    params.append(key, String(value));
  }
}

/** Encodes a query object. `undefined` values are skipped. */
export function buildQuery(query: Readonly<Record<string, QueryValue>> | undefined): string {
  if (!query) return "";
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) appendQuery(params, key, value);
  const qs = params.toString();
  return qs ? `?${qs}` : "";
}

/**
 * Thin `fetch` wrapper: auth header, timeout, abort, retries and error mapping.
 * @internal
 */
export class HttpClient {
  readonly #config: HttpClientConfig;
  #rateLimit: RateLimitInfo | undefined;

  constructor(config: HttpClientConfig) {
    this.#config = config;
  }

  /** Rate-limit headers of the most recent response, if the API sent any. */
  get rateLimit(): RateLimitInfo | undefined {
    return this.#rateLimit;
  }

  /** Absolute URL for a path, without credentials. */
  url(path: string, query?: Readonly<Record<string, QueryValue>>): string {
    return `${this.#config.baseUrl}${path}${buildQuery(query)}`;
  }

  async get<T>(request: InternalRequest): Promise<T> {
    const { retries, minDelay, maxDelay } = this.#config.retry;
    for (let attempt = 0; ; attempt++) {
      try {
        return (await this.#attempt(request)) as T;
      } catch (error) {
        const delay =
          attempt < retries ? retryDelay(error, attempt, minDelay, maxDelay) : undefined;
        if (delay === undefined) throw error;
        await sleep(delay, request.signal);
      }
    }
  }

  async #attempt(request: InternalRequest): Promise<unknown> {
    const url = this.url(request.path, request.query);
    const timeout = request.timeout ?? this.#config.timeout;
    const userSignal = request.signal;
    userSignal?.throwIfAborted();

    const headers: Record<string, string> = {};
    for (const [name, value] of Object.entries(this.#config.headers)) {
      // Credentials are only ever set below, never through custom headers.
      if (!/^(x-api-key|authorization)$/i.test(name)) headers[name] = value;
    }
    headers.Accept = request.accept ?? "application/json";
    const auth = request.auth ?? "required";
    const credentials = this.#config.credentials;
    if (auth === "required" && !credentials) throw new MissingApiKeyError();
    if (auth !== "none" && credentials) headers[credentials.header] = credentials.value;

    const controller = new AbortController();
    let timedOut = false;
    const timer = setTimeout(() => {
      timedOut = true;
      controller.abort();
    }, timeout);
    const onUserAbort = (): void => controller.abort(userSignal?.reason);
    userSignal?.addEventListener("abort", onUserAbort, { once: true });

    try {
      let response: Response;
      try {
        response = await this.#config.fetch(url, {
          method: "GET",
          headers,
          signal: controller.signal,
        });
      } catch (cause) {
        if (userSignal?.aborted) throw userSignal.reason;
        if (timedOut) throw new RequestTimeoutError(timeout, { cause });
        throw new ConnectionError(`GET ${url} failed: ${describe(cause)}`, { cause });
      }

      const rateLimit = parseRateLimit(response.headers);
      if (rateLimit) this.#rateLimit = rateLimit;

      if (!response.ok) {
        throw createApiError({
          status: response.status,
          method: "GET",
          url,
          body: await readBody(response),
          rateLimit,
        });
      }

      if (request.responseType === "text") return await response.text();
      const text = await response.text();
      try {
        return JSON.parse(text) as unknown;
      } catch (cause) {
        throw new InvalidResponseError(`GET ${url} returned a body that is not valid JSON`, {
          cause,
        });
      }
    } catch (error) {
      // A body read can also be interrupted by the timeout or the caller.
      if (userSignal?.aborted) throw userSignal.reason;
      if (timedOut && !(error instanceof KachelmannError)) {
        throw new RequestTimeoutError(timeout, { cause: error });
      }
      throw error;
    } finally {
      clearTimeout(timer);
      userSignal?.removeEventListener("abort", onUserAbort);
    }
  }
}

const describe = (error: unknown): string => {
  if (!(error instanceof Error)) return String(error);
  const cause = error.cause instanceof Error ? `: ${error.cause.message}` : "";
  return `${error.message}${cause}`;
};

async function readBody(response: Response): Promise<unknown> {
  try {
    const text = await response.text();
    if (!text) return undefined;
    try {
      return JSON.parse(text) as unknown;
    } catch {
      return text.length > 2000 ? `${text.slice(0, 2000)}…` : text;
    }
  } catch {
    return undefined;
  }
}

const RETRYABLE_STATUS = new Set([500, 502, 503, 504]);

/** Delay before the next attempt, or `undefined` if the error must not be retried. */
function retryDelay(
  error: unknown,
  attempt: number,
  minDelay: number,
  maxDelay: number,
): number | undefined {
  const backoff = Math.min(maxDelay, minDelay * 2 ** attempt) * (0.5 + Math.random() * 0.5);

  if (error instanceof RateLimitError) {
    const retryAfter = error.retryAfter;
    if (!retryAfter) return backoff;
    const wait = retryAfter.getTime() - Date.now();
    return wait <= maxDelay ? Math.max(0, wait) : undefined;
  }
  if (error instanceof ServerError) {
    return RETRYABLE_STATUS.has((error as ApiError).status) ? backoff : undefined;
  }
  if (error instanceof ConnectionError || error instanceof RequestTimeoutError) return backoff;
  return undefined;
}
