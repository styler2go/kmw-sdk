import { afterEach, describe, expect, it, vi } from "vitest";
import { Kachelmann } from "../src/index.js";
import { createClient, fixture, LOCATION, mockFetch } from "./helpers.js";

afterEach(() => {
  vi.unstubAllEnvs();
});

describe("Kachelmann", () => {
  it("reads the API key from KACHELMANN_API_KEY", async () => {
    vi.stubEnv("KACHELMANN_API_KEY", "env-key-not-real");
    const { fetch, requests } = mockFetch(await fixture("astronomy"));
    await new Kachelmann({ fetch }).tools.astronomy(LOCATION);
    expect(requests[0]?.headers.get("x-api-key")).toBe("env-key-not-real");
  });

  it("prefers the apiKey option over the environment", async () => {
    vi.stubEnv("KACHELMANN_API_KEY", "env-key-not-real");
    const { fetch, requests } = mockFetch(await fixture("astronomy"));
    await new Kachelmann({ apiKey: "option-key", fetch }).tools.astronomy(LOCATION);
    expect(requests[0]?.headers.get("x-api-key")).toBe("option-key");
  });

  it("uses a custom base URL without a trailing slash", async () => {
    const { client, requests } = createClient([await fixture("astronomy")], {
      baseUrl: "https://proxy.example.invalid/kmw/",
    });
    await client.tools.astronomy(LOCATION);
    expect(requests[0]?.url.href).toBe(
      "https://proxy.example.invalid/kmw/tools/astronomy/12.5/-30.25",
    );
  });

  it("validates options", () => {
    expect(() => new Kachelmann({ timeout: -1 })).toThrow(RangeError);
    expect(() => new Kachelmann({ retry: Number.NaN })).toThrow(RangeError);
    // @ts-expect-error invalid on purpose
    expect(() => new Kachelmann({ units: "kelvin" })).toThrow(TypeError);
  });

  it.each([
    [{ lat: 91, lon: 0 }],
    [{ lat: 0, lon: -181 }],
    [{ lat: Number.NaN, lon: 0 }],
    [{ lat: "50", lon: 8 }],
  ])("rejects invalid coordinates %j without a request", async (location) => {
    const { client, requests } = createClient([{}]);
    // @ts-expect-error some cases are invalid on purpose
    await expect(client.current(location)).rejects.toThrow(RangeError);
    expect(requests).toHaveLength(0);
  });
});

describe("current()", () => {
  it("sends the client's units and normalizes the values", async () => {
    const { client, requests } = createClient([await fixture("current")]);
    const current = await client.current(LOCATION);
    expect(requests[0]?.url.pathname).toBe("/v02/current/12.5/-30.25");
    expect(requests[0]?.url.searchParams.get("units")).toBe("metric");
    expect(current.systemOfUnits).toBe("metric");
    expect(current.data.temp?.value).toBe(23.4);
    expect(current.data.temp?.source).toBe("OBSERVATION");
    expect(current.data.temp?.station?.name).toBe("Example Station Alpha");
    expect(current.data.isDay?.value).toBe(true);
    // a missing value becomes null
    expect(current.data.snowHeight?.value).toBeNull();
  });

  it("allows overriding units per call", async () => {
    const { client, requests } = createClient([{ lat: 1, lon: 2, data: [] }], {
      units: "metric",
    });
    const current = await client.current(LOCATION, { units: "imperial" });
    expect(requests[0]?.url.searchParams.get("units")).toBe("imperial");
    // systemOfUnits falls back to the requested units, `data: []` becomes `{}`
    expect(current.systemOfUnits).toBe("imperial");
    expect(current.data).toEqual({});
  });
});
