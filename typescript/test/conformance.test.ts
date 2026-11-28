/**
 * Runs the language-neutral cases in `conformance/cases` against the
 * TypeScript SDK. `UPDATE_CONFORMANCE=1 npm test` (re)writes the golden
 * results in `conformance/results`, which the other SDKs compare against.
 */
import { mkdirSync, readdirSync, readFileSync, writeFileSync } from "node:fs";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import {
  ApiError,
  AuthenticationError,
  BadRequestError,
  ConnectionError,
  InvalidResponseError,
  Kachelmann,
  type KachelmannOptions,
  MissingApiKeyError,
  NotFoundError,
  PermissionDeniedError,
  RateLimitError,
  RequestTimeoutError,
  ServerError,
} from "../src/index.js";
import * as units from "../src/units.js";

const ROOT = new URL("../../conformance/", import.meta.url);
const UPDATE = process.env.UPDATE_CONFORMANCE === "1";
const DEFAULT_ORIGIN = "https://api.kachelmannwetter.com";
const TEST_KEY = "test-key-not-real";

interface CaseResponse {
  readonly status?: number;
  readonly headers?: Record<string, string>;
  readonly fixture?: string;
  readonly body?: unknown;
  readonly text?: string;
  readonly networkError?: boolean;
}

interface ExpectedRequest {
  readonly origin?: string;
  readonly path: string;
  readonly query: Record<string, string>;
  readonly headers?: Record<string, string>;
  readonly absentHeaders?: string[];
}

interface ExpectedError {
  readonly type: string;
  readonly status?: number;
  readonly messageContains?: string[];
  readonly messageNotContains?: string[];
  readonly problem?: unknown;
  readonly retryAfter?: string;
}

interface ConformanceCase {
  readonly id: string;
  readonly description: string;
  readonly client?: Record<string, unknown>;
  readonly call: { readonly method: string; readonly args: unknown[] };
  readonly responses: CaseResponse[];
  readonly expect: {
    readonly requests: ExpectedRequest[];
    readonly golden?: boolean;
    readonly result?: unknown;
    readonly error?: ExpectedError;
    readonly rateLimit?: { readonly limit: number; readonly remaining: number };
  };
}

const readJson = (path: string): unknown => JSON.parse(readFileSync(new URL(path, ROOT), "utf8"));

const suites = readdirSync(new URL("cases/", ROOT))
  .filter((name) => name.endsWith(".json"))
  .sort()
  .map((name) => ({
    name: name.replace(/\.json$/, ""),
    cases: readJson(`cases/${name}`) as ConformanceCase[],
  }));

/** Maps SDK errors to the neutral names used in the cases. */
function errorType(error: unknown): string {
  const types: [new (...args: never[]) => unknown, string][] = [
    [BadRequestError, "BadRequest"],
    [AuthenticationError, "Authentication"],
    [PermissionDeniedError, "PermissionDenied"],
    [NotFoundError, "NotFound"],
    [RateLimitError, "RateLimit"],
    [ServerError, "Server"],
    [ApiError, "Api"],
    [RequestTimeoutError, "Timeout"],
    [ConnectionError, "Connection"],
    [InvalidResponseError, "InvalidResponse"],
    [MissingApiKeyError, "MissingApiKey"],
    [TypeError, "InvalidArgument"],
    [RangeError, "InvalidArgument"],
  ];
  return types.find(([type]) => error instanceof type)?.[1] ?? `unknown (${String(error)})`;
}

function toResponse(spec: CaseResponse): Response {
  if (spec.networkError) throw new TypeError("fetch failed");
  const headers = new Headers(spec.headers);
  let body: string;
  if (spec.text !== undefined) {
    body = spec.text;
  } else {
    body = JSON.stringify(spec.fixture ? readJson(`fixtures/${spec.fixture}.json`) : spec.body);
    if (!headers.has("content-type")) headers.set("content-type", "application/json");
  }
  return new Response(body, { status: spec.status ?? 200, headers });
}

function clientOptions(
  spec: Record<string, unknown> = {},
  fetchStub: typeof fetch,
): KachelmannOptions {
  const options: Record<string, unknown> = { fetch: fetchStub, apiKey: TEST_KEY };
  for (const [key, value] of Object.entries(spec)) {
    if (value === null) delete options[key];
    else options[key] = value;
  }
  return options as KachelmannOptions;
}

function resolveMethod(client: Kachelmann, method: string): (...args: unknown[]) => unknown {
  const path = method.split(".");
  let target: unknown = path[0] === "units" ? units : client;
  let owner: unknown = target;
  for (const key of path[0] === "units" ? path.slice(1) : path) {
    owner = target;
    target = (target as Record<string, unknown>)[key];
  }
  if (typeof target !== "function") throw new Error(`Unknown method ${method}`);
  return (target as (...args: unknown[]) => unknown).bind(owner);
}

/** JSON round trip, so `undefined` and `Date` look the way the golden files store them. */
const plain = (value: unknown): unknown =>
  value === undefined ? null : JSON.parse(JSON.stringify(value));

describe("conformance", () => {
  let savedEnv: string | undefined;
  beforeEach(() => {
    savedEnv = process.env.KACHELMANN_API_KEY;
    delete process.env.KACHELMANN_API_KEY;
  });
  afterEach(() => {
    if (savedEnv !== undefined) process.env.KACHELMANN_API_KEY = savedEnv;
  });

  for (const suite of suites) {
    describe(suite.name, () => {
      for (const testCase of suite.cases) {
        it(`${testCase.id}: ${testCase.description}`, async () => {
          const requests: { url: URL; headers: Headers }[] = [];
          const fetchStub = (async (input: RequestInfo | URL, init?: RequestInit) => {
            requests.push({ url: new URL(String(input)), headers: new Headers(init?.headers) });
            const spec = testCase.responses[requests.length - 1];
            if (!spec) throw new Error("unexpected request");
            return toResponse(spec);
          }) as typeof fetch;

          let result: unknown;
          let error: unknown;
          let client: Kachelmann | undefined;
          try {
            client = new Kachelmann(clientOptions(testCase.client, fetchStub));
            result = await resolveMethod(client, testCase.call.method)(...testCase.call.args);
          } catch (caught) {
            error = caught;
          }

          const { expect: want } = testCase;
          expect(requests.length, "number of requests").toBe(want.requests.length);
          want.requests.forEach((expected, index) => {
            const actual = requests[index];
            if (!actual) return;
            expect(actual.url.origin).toBe(expected.origin ?? DEFAULT_ORIGIN);
            expect(actual.url.pathname).toBe(expected.path);
            expect(Object.fromEntries(actual.url.searchParams)).toEqual(expected.query);
            for (const [name, value] of Object.entries(expected.headers ?? {})) {
              expect(actual.headers.get(name), `header ${name}`).toBe(value);
            }
            for (const name of expected.absentHeaders ?? []) {
              expect(actual.headers.has(name), `header ${name} must be absent`).toBe(false);
            }
          });

          if (want.error) {
            expect(error, "expected an error").toBeDefined();
            expect(errorType(error)).toBe(want.error.type);
            const message = (error as Error).message;
            if (want.error.status !== undefined)
              expect((error as ApiError).status).toBe(want.error.status);
            for (const part of want.error.messageContains ?? []) expect(message).toContain(part);
            for (const part of want.error.messageNotContains ?? [])
              expect(message).not.toContain(part);
            if (want.error.problem !== undefined)
              expect((error as ApiError).problem).toEqual(want.error.problem);
            if (want.error.retryAfter !== undefined) {
              expect((error as RateLimitError).retryAfter?.getTime()).toBe(
                Date.parse(want.error.retryAfter),
              );
            }
            return;
          }

          if (error) throw error;
          if (want.rateLimit) {
            expect(client?.rateLimit?.limit).toBe(want.rateLimit.limit);
            expect(client?.rateLimit?.remaining).toBe(want.rateLimit.remaining);
          }
          if (want.golden) {
            const file = `results/${testCase.id}.json`;
            if (UPDATE) {
              mkdirSync(new URL("results/", ROOT), { recursive: true });
              writeFileSync(new URL(file, ROOT), `${JSON.stringify(plain(result), null, 2)}\n`);
            }
            expect(plain(result)).toEqual(readJson(file));
          } else {
            expect(plain(result)).toEqual(want.result);
          }
        });
      }
    });
  }
});
