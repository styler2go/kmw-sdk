import { Kachelmann, type KachelmannOptions } from "../src/index.js";

/** A dummy key. Real keys never appear in tests. */
export const TEST_KEY = "test-key-not-real";

/** Synthetic coordinates (open sea), never a real user location. */
export const LOCATION = { lat: 12.5, lon: -30.25 } as const;

export interface RecordedRequest {
  readonly url: URL;
  readonly headers: Headers;
  readonly signal: AbortSignal | undefined;
}

type Responder = (request: RecordedRequest) => Response | Promise<Response>;

export const json = (body: unknown, init: ResponseInit = {}): Response =>
  new Response(JSON.stringify(body), {
    status: 200,
    ...init,
    headers: { "content-type": "application/json", ...init.headers },
  });

/** A `fetch` stub that answers with the given responders in order (the last one repeats). */
export function mockFetch(...responders: (Responder | Response | unknown)[]): {
  fetch: typeof fetch;
  requests: RecordedRequest[];
} {
  const requests: RecordedRequest[] = [];
  const fetchStub = async (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
    const request: RecordedRequest = {
      url: new URL(String(input)),
      headers: new Headers(init?.headers),
      signal: init?.signal ?? undefined,
    };
    requests.push(request);
    const responder = responders[Math.min(requests.length - 1, responders.length - 1)];
    if (typeof responder === "function") return (responder as Responder)(request);
    if (responder instanceof Response) return responder.clone();
    return json(responder);
  };
  return { fetch: fetchStub as typeof fetch, requests };
}

/** A client wired to a fetch stub. */
export function createClient<U extends "metric" | "imperial" = "metric">(
  responders: unknown[],
  options: KachelmannOptions<U> = {},
): { client: Kachelmann<U>; requests: RecordedRequest[] } {
  const { fetch, requests } = mockFetch(...responders);
  const client = new Kachelmann<U>({ apiKey: TEST_KEY, fetch, ...options });
  return { client, requests };
}

/** Loads a synthetic fixture from `conformance/fixtures` (shared by all SDKs). */
export async function fixture(name: string): Promise<unknown> {
  const { readFile } = await import("node:fs/promises");
  const text = await readFile(
    new URL(`../../conformance/fixtures/${name}.json`, import.meta.url),
    "utf8",
  );
  return JSON.parse(text) as unknown;
}
