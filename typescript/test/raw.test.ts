import { describe, expect, expectTypeOf, it } from "vitest";
import type {
  RawAstronomy,
  RawCurrentWeather,
  RawStandardForecast,
  RawStationSearch,
  StandardForecast,
} from "../src/index.js";
import { createClient, fixture, LOCATION } from "./helpers.js";

describe("raw responses", () => {
  it("forecast.standard({ raw: true }) returns the body unchanged", async () => {
    const body = await fixture("forecast-standard");
    const { client } = createClient([body]);
    const forecast = await client.forecast.standard(LOCATION, "3h", { raw: true });
    expectTypeOf(forecast).toEqualTypeOf<RawStandardForecast>();
    expect(forecast).toEqual(body);
  });

  it("raw: false and no option return the normalized response", async () => {
    const { client } = createClient([await fixture("forecast-standard")]);
    const forecast = await client.forecast.standard(LOCATION, "3h", { raw: false });
    expectTypeOf(forecast).toEqualTypeOf<StandardForecast<"metric">>();
    expect(Array.isArray(forecast.data)).toBe(true);
  });

  it("raw responses still send units and validate arguments", async () => {
    const { client, requests } = createClient([await fixture("forecast-3day")], {
      units: "imperial",
    });
    await client.forecast.threeDay(LOCATION, { raw: true, units: "metric" });
    expect(requests[0]?.url.searchParams.get("units")).toBe("metric");
    await expect(
      client.forecast.standard({ lat: 91, lon: 0 }, "1h", { raw: true }),
    ).rejects.toThrow(RangeError);
    expect(requests).toHaveLength(1);
  });

  it("every documented endpoint supports raw", async () => {
    const names = [
      "current",
      "forecast-advanced",
      "forecast-3day",
      "forecast-trend14days",
      "station-search",
      "station-latest",
      "station-observations-1h",
      "astronomy",
    ] as const;
    for (const name of names) {
      const body = await fixture(name === "forecast-advanced" ? "forecast-standard" : name);
      const { client } = createClient([body]);
      const result = await {
        current: () => client.current(LOCATION, { raw: true }),
        "forecast-advanced": () => client.forecast.advanced(LOCATION, "1h", { raw: true }),
        "forecast-3day": () => client.forecast.threeDay(LOCATION, { raw: true }),
        "forecast-trend14days": () => client.forecast.trend14Days(LOCATION, { raw: true }),
        "station-search": () => client.stations.search(LOCATION, { raw: true }),
        "station-latest": () => client.stations.latest("1", { raw: true }),
        "station-observations-1h": () => client.stations.observations("1", "1h", { raw: true }),
        astronomy: () => client.tools.astronomy(LOCATION, { raw: true }),
      }[name]();
      expect(result, name).toEqual(body);
    }
  });

  it("types raw responses after the OpenAPI spec", () => {
    const { client } = createClient([{}]);
    expectTypeOf(
      client.current(LOCATION, { raw: true }),
    ).resolves.toEqualTypeOf<RawCurrentWeather>();
    expectTypeOf(
      client.stations.search(LOCATION, { raw: true }),
    ).resolves.toEqualTypeOf<RawStationSearch>();
    expectTypeOf(
      client.tools.astronomy(LOCATION, { raw: true }),
    ).resolves.toEqualTypeOf<RawAstronomy>();
  });
});

describe("locations", () => {
  it("accepts { lat, lng }", async () => {
    const { client, requests } = createClient([await fixture("current")]);
    await client.current({ lat: 12.5, lng: -30.25 });
    expect(requests[0]?.url.pathname).toBe("/v02/current/12.5/-30.25");
  });

  it("accepts both keys if they agree and rejects a conflict", async () => {
    const { client, requests } = createClient([await fixture("astronomy")]);
    const both = { lat: 12.5, lon: -30.25, lng: -30.25 };
    await client.tools.astronomy(both);
    expect(requests[0]?.url.pathname).toBe("/v02/tools/astronomy/12.5/-30.25");
    await expect(client.tools.astronomy({ ...both, lng: 10 })).rejects.toThrow(TypeError);
    await expect(client.tools.astronomy({ lat: 0, lng: 181 })).rejects.toThrow(RangeError);
    // @ts-expect-error a longitude is required
    await expect(client.tools.astronomy({ lat: 0 })).rejects.toThrow(RangeError);
    expect(requests).toHaveLength(1);
  });
});
