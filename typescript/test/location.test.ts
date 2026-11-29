import { describe, expect, expectTypeOf, it } from "vitest";
import type { CurrentWeather, RawCurrentWeather, ThreeDayForecast } from "../src/index.js";
import { createClient, fixture, LOCATION } from "./helpers.js";

/** Calls the client method and its location-bound twin; both must send the same request and return the same value. */
async function same(
  name: string,
  direct: (client: ReturnType<typeof createClient>["client"]) => Promise<unknown>,
  bound: (
    place: ReturnType<ReturnType<typeof createClient>["client"]["location"]>,
  ) => Promise<unknown>,
): Promise<void> {
  const body = await fixture(name);
  const a = createClient([body]);
  const b = createClient([body]);
  const expected = await direct(a.client);
  const actual = await bound(b.client.location(LOCATION));
  expect(b.requests.map((r) => r.url.href)).toEqual(a.requests.map((r) => r.url.href));
  expect(actual).toEqual(expected);
}

describe("client.location()", () => {
  it("binds current()", () =>
    same(
      "current",
      (c) => c.current(LOCATION, { units: "imperial" }),
      (p) => p.current({ units: "imperial" }),
    ));

  it("binds the forecast methods", async () => {
    await same(
      "forecast-standard",
      (c) => c.forecast.standard(LOCATION, "3h"),
      (p) => p.forecast.standard("3h"),
    );
    await same(
      "forecast-standard",
      (c) => c.forecast.advanced(LOCATION, "1h", { raw: true }),
      (p) => p.forecast.advanced("1h", { raw: true }),
    );
    await same(
      "forecast-3day",
      (c) => c.forecast.threeDay(LOCATION, { minDays: 2 }),
      (p) => p.forecast.threeDay({ minDays: 2 }),
    );
    await same(
      "forecast-trend14days",
      (c) => c.forecast.trend14Days(LOCATION),
      (p) => p.forecast.trend14Days(),
    );
  });

  it("binds stations.search() and tools.astronomy()", async () => {
    await same(
      "station-search",
      (c) => c.stations.search(LOCATION, { radius: 10 }),
      (p) => p.stations.search({ radius: 10 }),
    );
    await same(
      "astronomy",
      (c) => c.tools.astronomy(LOCATION),
      (p) => p.tools.astronomy(),
    );
  });

  it("validates the location immediately and stores it as lat/lon", () => {
    const { client, requests } = createClient([]);
    expect(() => client.location({ lat: 91, lon: 0 })).toThrow(RangeError);
    expect(() => client.location({ lat: 1, lon: 2, lng: 3 } as never)).toThrow(TypeError);
    const place = client.location({ lat: 52.52, lng: 13.41 });
    expect(place.coordinates).toEqual({ lat: 52.52, lon: 13.41 });
    expect(Object.isFrozen(place)).toBe(true);
    expect(Object.isFrozen(place.coordinates)).toBe(true);
    expect(requests).toHaveLength(0);
  });

  it("keeps the overloads and unit types", () => {
    const { client } = createClient([]);
    const place = client.location(LOCATION);
    // Never called: checked by the type checker only.
    const types = () => {
      expectTypeOf(place.current()).resolves.toEqualTypeOf<CurrentWeather<"metric">>();
      expectTypeOf(place.current({ raw: true })).resolves.toEqualTypeOf<RawCurrentWeather>();
      expectTypeOf(place.forecast.threeDay({ units: "imperial" })).resolves.toEqualTypeOf<
        ThreeDayForecast<"imperial">
      >();
    };
    expect(typeof types).toBe("function");
  });
});
