import { describe, expect, it, vi } from "vitest";
import { PERMISSION_DENIED_HINT } from "../src/errors.js";
import { buildQuery } from "../src/http.js";
import {
  ApiError,
  AuthenticationError,
  BadRequestError,
  ConnectionError,
  InvalidResponseError,
  Kachelmann,
  MissingApiKeyError,
  NotFoundError,
  PermissionDeniedError,
  RateLimitError,
  RequestTimeoutError,
  ServerError,
} from "../src/index.js";
import { createClient, json, LOCATION, mockFetch, TEST_KEY } from "./helpers.js";

const astronomy = { lat: 1, lon: 2, timeZone: "UTC", run: "", nextFullMoon: "", nextNewMoon: "" };

describe("buildQuery", () => {
  it("skips undefined values and encodes nested values with brackets", () => {
    expect(buildQuery({ a: 1, b: undefined, c: "x y" })).toBe("?a=1&c=x+y");
    expect(decodeURIComponent(buildQuery({ threshold: { temp: 0.1, prec: 2 } }))).toBe(
      "?threshold[temp]=0.1&threshold[prec]=2",
    );
    expect(decodeURIComponent(buildQuery({ year: [2025, 2026] }))).toBe(
      "?year[0]=2025&year[1]=2026",
    );
    expect(buildQuery({})).toBe("");
    expect(buildQuery(undefined)).toBe("");
  });
});

describe("authentication", () => {
  it("sends the API key as X-API-Key header, never in the URL", async () => {
    const { client, requests } = createClient([astronomy]);
    await client.tools.astronomy(LOCATION);
    expect(requests[0]?.headers.get("x-api-key")).toBe(TEST_KEY);
    expect(requests[0]?.url.href).not.toContain(TEST_KEY);
  });

  it("throws MissingApiKeyError before any request when no key is configured", async () => {
    vi.stubEnv("KACHELMANN_API_KEY", "");
    const { fetch, requests } = mockFetch(astronomy);
    const client = new Kachelmann({ fetch });
    await expect(client.tools.astronomy(LOCATION)).rejects.toBeInstanceOf(MissingApiKeyError);
    expect(requests).toHaveLength(0);
    vi.unstubAllEnvs();
  });

  it("ignores credentials passed through custom headers", async () => {
    const { client, requests } = createClient([astronomy], {
      headers: { "x-api-key": "other", Authorization: "Bearer x", "X-Trace": "1" },
    });
    await client.tools.astronomy(LOCATION);
    expect(requests[0]?.headers.get("x-api-key")).toBe(TEST_KEY);
    expect(requests[0]?.headers.get("authorization")).toBeNull();
    expect(requests[0]?.headers.get("x-trace")).toBe("1");
  });
});

describe("error mapping", () => {
  it.each([
    [400, BadRequestError],
    [401, AuthenticationError],
    [403, PermissionDeniedError],
    [404, NotFoundError],
    [429, RateLimitError],
    [500, ServerError],
    [503, ServerError],
    [418, ApiError],
  ])("maps HTTP %i to %s", async (status, ErrorClass) => {
    const { client } = createClient([
      json({ title: "Problem", detail: "Something is off" }, { status }),
    ]);
    const error = await client.tools.astronomy(LOCATION).catch((e: unknown) => e);
    expect(error).toBeInstanceOf(ErrorClass);
    expect(error).toBeInstanceOf(ApiError);
    const apiError = error as ApiError;
    expect(apiError.status).toBe(status);
    expect(apiError.problem?.detail).toBe("Something is off");
    expect(apiError.message).toContain("Problem: Something is off");
    expect(apiError.message).not.toContain(TEST_KEY);
  });

  it("mentions API locations in the message of a 403", async () => {
    const { client } = createClient([
      json(
        { title: "AccessDenied", detail: "You do not have enough rights to access this ressource" },
        { status: 403 },
      ),
    ]);
    const error = await client.forecast.threeDay(LOCATION).catch((e: unknown) => e);
    expect(error).toBeInstanceOf(PermissionDeniedError);
    const { message, problem } = error as PermissionDeniedError;
    expect(message).toContain("(AccessDenied: You do not have enough rights");
    expect(message).toContain("Manage API locations");
    expect(message).toContain("radius above 25 km");
    expect(message.endsWith(PERMISSION_DENIED_HINT)).toBe(true);
    expect(problem?.detail).toBe("You do not have enough rights to access this ressource");
  });

  it("exposes retryAfter on RateLimitError", async () => {
    const { client } = createClient([
      json(
        { title: "Too Many Requests" },
        { status: 429, headers: { "x-ratelimit-retry-after": "2030-01-01T00:00:00Z" } },
      ),
    ]);
    const error = (await client.tools
      .astronomy(LOCATION)
      .catch((e: unknown) => e)) as RateLimitError;
    expect(error.retryAfter?.toISOString()).toBe("2030-01-01T00:00:00.000Z");
  });

  it("throws InvalidResponseError for a body that is not JSON", async () => {
    const { client } = createClient([new Response("<html>", { status: 200 })]);
    await expect(client.tools.astronomy(LOCATION)).rejects.toBeInstanceOf(InvalidResponseError);
  });

  it("throws InvalidResponseError for an unexpected JSON shape", async () => {
    const { client } = createClient([[1, 2, 3]]);
    await expect(client.tools.astronomy(LOCATION)).rejects.toBeInstanceOf(InvalidResponseError);
  });

  it("wraps network failures in ConnectionError", async () => {
    const { client } = createClient([
      () => {
        throw new TypeError("fetch failed");
      },
    ]);
    const error = await client.tools.astronomy(LOCATION).catch((e: unknown) => e);
    expect(error).toBeInstanceOf(ConnectionError);
    expect((error as Error).cause).toBeInstanceOf(TypeError);
  });
});

describe("rate limit info", () => {
  it("records the x-ratelimit headers of the last response", async () => {
    const { client } = createClient([
      json(astronomy, { headers: { "x-ratelimit-limit": "700", "x-ratelimit-remaining": "699" } }),
    ]);
    expect(client.rateLimit).toBeUndefined();
    await client.tools.astronomy(LOCATION);
    expect(client.rateLimit).toEqual({ limit: 700, remaining: 699 });
  });
});

describe("timeouts and aborts", () => {
  const hang = (request: { signal: AbortSignal | undefined }): Promise<Response> =>
    new Promise((_, reject) => {
      request.signal?.addEventListener("abort", () => reject(request.signal?.reason));
    });

  it("throws RequestTimeoutError after the timeout", async () => {
    const { client } = createClient([hang], { timeout: 20 });
    const error = await client.tools.astronomy(LOCATION).catch((e: unknown) => e);
    expect(error).toBeInstanceOf(RequestTimeoutError);
    expect((error as RequestTimeoutError).timeout).toBe(20);
  });

  it("honours a per-call timeout", async () => {
    const { client } = createClient([hang], { timeout: 60_000 });
    await expect(client.tools.astronomy(LOCATION, { timeout: 10 })).rejects.toBeInstanceOf(
      RequestTimeoutError,
    );
  });

  it("re-throws the reason of the caller's AbortSignal unchanged", async () => {
    const { client } = createClient([hang]);
    const controller = new AbortController();
    const reason = new Error("user cancelled");
    const promise = client.tools.astronomy(LOCATION, { signal: controller.signal });
    controller.abort(reason);
    await expect(promise).rejects.toBe(reason);
  });

  it("does not send a request for an already aborted signal", async () => {
    const { client, requests } = createClient([astronomy]);
    const signal = AbortSignal.abort(new Error("early"));
    await expect(client.tools.astronomy(LOCATION, { signal })).rejects.toThrow("early");
    expect(requests).toHaveLength(0);
  });
});

describe("retries", () => {
  it("does not retry by default", async () => {
    const { client, requests } = createClient([json({}, { status: 503 }), astronomy]);
    await expect(client.tools.astronomy(LOCATION)).rejects.toBeInstanceOf(ServerError);
    expect(requests).toHaveLength(1);
  });

  it("retries 5xx and connection errors when enabled", async () => {
    const { client, requests } = createClient(
      [
        json({}, { status: 503 }),
        () => {
          throw new TypeError("socket hang up");
        },
        astronomy,
      ],
      { retry: { retries: 2, minDelay: 0 } },
    );
    await expect(client.tools.astronomy(LOCATION)).resolves.toMatchObject({ timeZone: "UTC" });
    expect(requests).toHaveLength(3);
  });

  it("does not retry client errors", async () => {
    const { client, requests } = createClient([json({}, { status: 400 }), astronomy], {
      retry: 3,
    });
    await expect(client.tools.astronomy(LOCATION)).rejects.toBeInstanceOf(BadRequestError);
    expect(requests).toHaveLength(1);
  });

  it("does not retry a 429 whose retry-after is beyond maxDelay", async () => {
    const later = new Date(Date.now() + 3_600_000).toISOString();
    const { client, requests } = createClient(
      [json({}, { status: 429, headers: { "x-ratelimit-retry-after": later } }), astronomy],
      { retry: { retries: 2, minDelay: 0, maxDelay: 1000 } },
    );
    await expect(client.tools.astronomy(LOCATION)).rejects.toBeInstanceOf(RateLimitError);
    expect(requests).toHaveLength(1);
  });

  it("retries a 429 whose retry-after has passed", async () => {
    const past = new Date(Date.now() - 1000).toISOString();
    const { client, requests } = createClient(
      [json({}, { status: 429, headers: { "x-ratelimit-retry-after": past } }), astronomy],
      { retry: { retries: 1, minDelay: 0 } },
    );
    await expect(client.tools.astronomy(LOCATION)).resolves.toBeDefined();
    expect(requests).toHaveLength(2);
  });
});
